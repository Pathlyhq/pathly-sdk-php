<?php

declare(strict_types=1);

namespace Pathly\Tests;

use Pathly\ApiError;
use Pathly\Client;
use Pathly\MaintenanceWindowInput;
use Pathly\ScenarioInput;
use Pathly\SlaTargetInput;
use Pathly\WebhookInput;
use PHPUnit\Framework\TestCase;

/**
 * The SDK against a server simulated from the API contract (see
 * ContractServer). Every operation of the contract must be called once by
 * this test, so a route added to the SDK without its contract, or the other
 * way round, breaks the build.
 */
final class ContractTest extends TestCase
{
    private const SCENARIO = '11111111-1111-4111-8111-111111111111';
    private const RUN = '22222222-2222-4222-8222-222222222222';
    private const INCIDENT = '33333333-3333-4333-8333-333333333333';
    private const SPACE = '44444444-4444-4444-8444-444444444444';
    private const PAGE = '55555555-5555-4555-8555-555555555555';
    private const WEBHOOK = '66666666-6666-4666-8666-666666666666';
    private const WINDOW = '77777777-7777-4777-8777-777777777777';
    private const TARGET = '88888888-8888-4888-8888-888888888888';

    private ContractServer $server;

    private Client $client;

    protected function setUp(): void
    {
        $this->server = new ContractServer();
        $this->client = new Client(
            token: 'test-token',
            baseUrl: 'https://api.test',
            sleep: static function (float $_): void {},
            transport: $this->server,
        );
    }

    public function testEveryOperationOfTheContract(): void
    {
        $s = $this->server;
        $c = $this->client;

        // Scenarios and Space filing.
        $s->on('post_v1_scenarios', static fn (array $call): array => [201, ['id' => self::SCENARIO] + $call['body']]);
        $created = $c->createScenario(new ScenarioInput(
            name: 'Checkout',
            type: 'http',
            url: 'https://shop.example.com/',
            intervalSec: 300,
            spaceId: self::SPACE,
        ));
        self::assertSame(self::SPACE, $created->spaceId);
        self::assertNotEmpty($s->last()['headers']['Idempotency-Key']);

        $s->on('get_v1_scenarios__id_', static fn (): array => ['id' => self::SCENARIO, 'name' => 'Checkout']);
        self::assertNull($c->getScenario(self::SCENARIO)->spaceId);

        $s->on('patch_v1_scenarios__id_', static fn (array $call): array => ['id' => self::SCENARIO] + $call['body']);
        $c->updateScenario(self::SCENARIO, new ScenarioInput(name: 'Checkout 2'));
        self::assertNull($c->moveScenarioToSpace(self::SCENARIO, null)->spaceId);
        self::assertSame(['spaceId' => null], $s->last()['body']);

        $s->on('get_v1_scenarios', static fn (array $call): array => [
            'items' => [['id' => self::SCENARIO, 'spaceId' => $call['query']['space_id'] ?? null]],
        ]);
        self::assertSame(self::SPACE, $c->listScenarios(self::SPACE)[0]->spaceId);
        self::assertSame(['space_id' => self::SPACE, 'limit' => '200'], $s->last()['query']);
        $c->listScenarios();
        self::assertSame(['limit' => '200'], $s->last()['query']);

        $c->muteScenario(self::SCENARIO, '2099-01-01T00:00:00Z');
        $s->on('post_v1_scenarios__id__baseline', static fn (): array => ['ok' => true, 'baselineRunId' => self::RUN]);
        self::assertSame(self::RUN, $c->setScenarioBaseline(self::SCENARIO));
        $c->deleteScenario(self::SCENARIO);

        // Runs.
        $s->on('post_v1_scenarios__id__run', static fn (): array => ['ok' => true, 'queued' => true, 'jobId' => 'job-1']);
        self::assertTrue($c->runScenario(self::SCENARIO)['queued']);
        $s->on('get_v1_runs', static fn (array $call): array => isset($call['query']['cursor'])
            ? ['items' => [['id' => self::RUN, 'status' => 'ok']]]
            : ['items' => [['id' => self::RUN, 'status' => 'fail', 'latency_ms' => 812, 'extra' => 1]], 'nextCursor' => 'next']);
        $runs = $c->listRuns(self::SCENARIO);
        self::assertSame(['fail', 'ok'], array_map(static fn ($r) => $r->status, $runs));
        self::assertSame(812, $runs[0]->latencyMs);
        self::assertSame(1, $runs[0]->raw['extra']);
        self::assertSame(self::SCENARIO, $s->last()['query']['scenarioId']);
        $c->listRuns();
        self::assertArrayNotHasKey('scenarioId', $s->last()['query']);
        $s->on('get_v1_runs__id_', static fn (): array => ['id' => self::RUN, 'status' => 'fail', 'screenshotUrl' => 'https://api.example/s']);
        self::assertSame('https://api.example/s', $c->getRun(self::RUN)->screenshotUrl);

        // Incidents and members.
        $s->on('get_v1_incidents', static fn (): array => ['items' => [['id' => self::INCIDENT, 'monitor_id' => self::SCENARIO, 'status' => 'open']]]);
        self::assertSame('open', $c->listIncidents()[0]->status);
        $s->on('patch_v1_incidents__id_', static fn (array $call): array => ['item' => ['id' => self::INCIDENT] + $call['body']]);
        $closed = $c->updateIncident(self::INCIDENT, status: 'resolved', postmortem: 'CDN purge', publicPostmortem: true);
        self::assertSame('resolved', $closed->status);
        self::assertSame(['status' => 'resolved', 'postmortem' => 'CDN purge', 'publicPostmortem' => true], $s->last()['body']);
        $s->on('get_v1_members', static fn (): array => ['items' => [['id' => 'u1', 'email' => 'ops@example.com', 'role' => 'owner']]]);
        self::assertSame('owner', $c->listMembers()[0]->role);

        // Spaces.
        $s->on('post_v1_spaces', static fn (array $call): array => [201, ['id' => self::SPACE] + $call['body']]);
        self::assertSame('client', $c->createSpace('Client A', 'client')->kind);
        $c->createSpace('Client B');
        self::assertSame(['name' => 'Client B'], $s->last()['body']);
        $s->on('get_v1_spaces__id_', static fn (): array => ['id' => self::SPACE, 'scenarioIds' => [self::SCENARIO]]);
        self::assertSame([self::SCENARIO], $c->getSpace(self::SPACE)->scenarioIds);
        $s->on('patch_v1_spaces__id_', static fn (array $call): array => ['id' => self::SPACE] + $call['body']);
        self::assertSame('Client C', $c->updateSpace(self::SPACE, name: 'Client C')->name);
        $s->on('get_v1_spaces', static fn (): array => ['items' => [['id' => self::SPACE, 'sites' => 1]], 'maxSpaces' => 5]);
        self::assertSame(1, $c->listSpaces()[0]->sites);
        $c->archiveSpace(self::SPACE);

        // Status pages.
        $page = ['id' => self::PAGE, 'kind' => 'space', 'spaceId' => self::SPACE, 'slug' => 'acme/a', 'public' => false];
        $s->on('post_v1_status_pages', static fn (array $call): array => [201, $call['body'] + $page]);
        self::assertSame('space', $c->createStatusPage(spaceId: self::SPACE, idempotencyKey: 'idem-1')->kind);
        self::assertSame('idem-1', $s->last()['headers']['Idempotency-Key']);
        $c->createStatusPage();
        self::assertSame([], $s->last()['body']);
        $s->on('get_v1_status_pages__id_', static fn (): array => $page);
        self::assertSame('acme/a', $c->getStatusPage(self::PAGE)->slug);
        $s->on('patch_v1_status_pages__id_', static fn (array $call): array => $call['body'] + $page);
        self::assertTrue($c->updateStatusPage(self::PAGE, public: true)->public);
        $s->on('get_v1_status_pages', static fn (): array => ['items' => [$page]]);
        self::assertCount(1, $c->listStatusPages());

        // Settings, account, SLA.
        $s->on('get_v1_settings', static fn (): array => ['settings' => ['timezone' => 'Europe/Paris']]);
        self::assertSame('Europe/Paris', $c->getSettings()['timezone']);
        $s->on('patch_v1_settings', static fn (array $call): array => ['settings' => $call['body']]);
        self::assertSame([30, 7], $c->updateSettings(['alertEmails' => ['ops@example.com'], 'sslWarnDays' => [30, 7]])['sslWarnDays']);
        $s->on('get_v1_account', static fn (): array => [
            'organization' => ['id' => 'o', 'name' => 'Acme'],
            'space' => null,
            'plan' => ['id' => 'solo', 'name' => 'Solo'],
            'quotas' => ['flow' => ['used' => 1, 'limit' => 3, 'remaining' => 2]],
        ]);
        self::assertSame(2, $c->getAccount()['quotas']['flow']['remaining']);
        $s->on('get_v1_sla', static fn (): array => ['items' => [['id' => self::TARGET, 'objectivePct' => 99.9, 'status' => ['state' => 'ok']]]]);
        $sla = $c->getSla();
        self::assertSame(99.9, $sla[0]->objectivePct);
        self::assertSame(['state' => 'ok'], $sla[0]->status);

        // 0.1 surface.
        $s->on('post_v1_webhooks', static fn (): array => [201, ['id' => self::WEBHOOK, 'secret' => 's']]);
        $c->createWebhook(new WebhookInput('https://hooks.example.com/p', ['run.failed']));
        $s->on('get_v1_webhooks__id_', static fn (): array => ['id' => self::WEBHOOK]);
        $c->getWebhook(self::WEBHOOK);
        $s->on('get_v1_webhooks', static fn (): array => ['items' => [['id' => self::WEBHOOK]]]);
        self::assertCount(1, $c->listWebhooks());
        $c->deleteWebhook(self::WEBHOOK);
        $s->on('post_v1_maintenance_windows', static fn (): array => [201, ['id' => self::WINDOW]]);
        $c->createMaintenanceWindow(new MaintenanceWindowInput(
            monitorId: self::SCENARIO,
            startsAt: '2099-01-01T00:00:00Z',
            endsAt: '2099-01-01T01:00:00Z',
        ));
        $s->on('get_v1_maintenance_windows__id_', static fn (): array => ['id' => self::WINDOW]);
        $c->getMaintenanceWindow(self::WINDOW);
        $c->listMaintenanceWindows();
        $c->deleteMaintenanceWindow(self::WINDOW);
        $s->on('put_v1_sla_targets', static fn (): array => ['id' => self::TARGET]);
        $c->upsertSlaTarget(new SlaTargetInput(objectivePct: 99.9, windowDays: 30, monitorId: self::SCENARIO));
        $s->on('get_v1_sla_targets__id_', static fn (): array => ['id' => self::TARGET]);
        $c->getSlaTarget(self::TARGET);
        $c->listSlaTargets();
        $c->deleteSlaTarget(self::TARGET);
        $s->on('get_v1_usage', static fn (): array => ['planId' => 'solo']);
        $c->ping();

        self::assertSame([], $s->violations);
        $called = array_unique(array_map(static fn (array $call): string => $call['operationId'], $s->calls));
        self::assertSame([], array_values(array_diff($s->operationIds(), $called)));
    }

    public function testTheServerRejectsWhatTheContractDoesNotDescribe(): void
    {
        foreach ([
            ['PATCH', '/v1/spaces/' . self::SPACE, ['colour' => 'red']],
            ['GET', '/v1/nowhere', null],
            ['GET', '/v1/runs/not-a-uuid', null],
            ['GET', '/v1/runs?verbose=1', null],
        ] as [$method, $path, $body]) {
            try {
                $this->client->request($method, $path, $body);
                self::fail('accepted: ' . $method . ' ' . $path);
            } catch (ApiError $e) {
                self::assertSame(400, $e->statusCode);
            }
        }
        self::assertCount(4, $this->server->violations);
    }

    public function testValidator(): void
    {
        $schema = [
            'type' => 'object',
            'required' => ['a'],
            'additionalProperties' => false,
            'properties' => [
                'a' => ['type' => 'integer'],
                'b' => ['type' => 'array', 'items' => ['type' => 'string', 'format' => 'email']],
                'c' => ['type' => 'string', 'enum' => ['x']],
                'd' => ['type' => 'boolean'],
                'e' => ['type' => 'number'],
                'f' => ['type' => 'string', 'format' => 'date-time'],
            ],
        ];
        $ok = json_decode('{"a":1,"b":["a@b.c"],"c":"x","d":true,"e":1.5,"f":"2099-01-01T00:00:00Z"}');
        self::assertSame([], ContractServer::validate($ok, $schema));
        $bad = json_decode('{"b":["nope"],"c":"y","d":1,"e":"1","f":"x","z":1}');
        self::assertCount(7, ContractServer::validate($bad, $schema));
        self::assertCount(1, ContractServer::validate([], $schema));
        self::assertCount(1, ContractServer::validate(null, ['type' => 'string']));
    }
}
