<?php

declare(strict_types=1);

namespace Pathly;

/**
 * HTTP client for the Pathly public `/v1` API.
 *
 * Hand-written so creates stay idempotent, Retry-After is honoured, and a
 * missing resource (404) stays distinct from a transport failure.
 */
final class Client
{
    public const DEFAULT_BASE_URL = 'https://api.pathlyhq.com';
    public const MAX_ATTEMPTS = 4;
    public const MAX_RETRY_WAIT = 90.0;
    public const PAGE_SIZE = 200;
    public const MAX_PAGES = 200;

    public readonly string $baseUrl;

    private string $token;

    /** @var callable(float): void */
    private $sleep;

    /**
     * @var callable(string, string, array<string, string>, ?string, float): array{status:int, body:string, headers:array<string, string>}
     */
    private $transport;

    public function __construct(
        ?string $token = null,
        ?string $baseUrl = null,
        public readonly float $timeout = 30.0,
        public readonly string $userAgent = Version::USER_AGENT,
        ?callable $sleep = null,
        ?callable $transport = null,
    ) {
        $resolved = trim($token ?? (getenv('PATHLY_API_TOKEN') ?: ''));
        if ($resolved === '') {
            throw new \InvalidArgumentException(
                'PATHLY_API_TOKEN is required. Export it, or pass $token to Client().',
            );
        }
        $url = trim($baseUrl ?? (getenv('PATHLY_API_URL') ?: ''));
        if ($url === '') {
            $url = self::DEFAULT_BASE_URL;
        }
        $this->baseUrl = rtrim($url, '/');
        $this->token = $resolved;
        $this->sleep = $sleep ?? static function (float $seconds): void {
            if ($seconds > 0) {
                usleep((int) round($seconds * 1_000_000));
            }
        };
        $this->transport = $transport ?? [$this, 'defaultTransport'];
    }

    /**
     * @param array<string, string> $headers
     * @return array{status:int, body:string, headers:array<string, string>}
     */
    private function defaultTransport(
        string $method,
        string $url,
        array $headers,
        ?string $body,
        float $timeout,
    ): array {
        $headerLines = [];
        foreach ($headers as $k => $v) {
            $headerLines[] = $k . ': ' . $v;
        }
        $opts = [
            'http' => [
                'method' => $method,
                'header' => implode("\r\n", $headerLines),
                'content' => $body ?? '',
                'timeout' => $timeout,
                'ignore_errors' => true,
            ],
        ];
        $ctx = stream_context_create($opts);
        $raw = @file_get_contents($url, false, $ctx);
        if ($raw === false) {
            throw new ApiError(0, sprintf('calling %s %s: transport failure', $method, parse_url($url, PHP_URL_PATH) ?: $url), parse_url($url, PHP_URL_PATH) ?: '');
        }
        $status = 0;
        $respHeaders = [];
        if (isset($http_response_header) && is_array($http_response_header)) {
            foreach ($http_response_header as $line) {
                if (preg_match('#^HTTP/\S+\s+(\d+)#', $line, $m)) {
                    $status = (int) $m[1];
                    continue;
                }
                $pos = strpos($line, ':');
                if ($pos !== false) {
                    $name = strtolower(trim(substr($line, 0, $pos)));
                    $respHeaders[$name] = trim(substr($line, $pos + 1));
                }
            }
        }

        return ['status' => $status, 'body' => $raw, 'headers' => $respHeaders];
    }

    /**
     * @param array<string, mixed>|null $body
     * @return array<string, mixed>|null
     */
    public function request(
        string $method,
        string $path,
        ?array $body = null,
        ?string $idempotencyKey = null,
        bool $expectJson = true,
    ): ?array {
        $payload = null;
        if ($body !== null) {
            // An empty PHP array would encode as a JSON list; the API wants an object.
            $encoded = json_encode($body === [] ? new \stdClass() : $body, JSON_THROW_ON_ERROR);
            $payload = $encoded;
        }

        for ($attempt = 1; $attempt < self::MAX_ATTEMPTS; $attempt++) {
            [$wait, $result, $err] = $this->attempt($method, $path, $payload, $idempotencyKey, $expectJson, $attempt, false);
            if ($wait <= 0) {
                if ($err !== null) {
                    throw $err;
                }

                return $result;
            }
            ($this->sleep)($wait);
        }

        [, $result, $err] = $this->attempt($method, $path, $payload, $idempotencyKey, $expectJson, self::MAX_ATTEMPTS, true);
        if ($err !== null) {
            throw $err;
        }

        return $result;
    }

    /**
     * @return array{0: float, 1: ?array<string, mixed>, 2: ?\Throwable}
     */
    private function attempt(
        string $method,
        string $path,
        ?string $payload,
        ?string $idempotencyKey,
        bool $expectJson,
        int $attempt,
        bool $last,
    ): array {
        $headers = [
            'Authorization' => 'Bearer ' . $this->token,
            'Accept' => 'application/json',
            'User-Agent' => $this->userAgent,
        ];
        if ($payload !== null) {
            $headers['Content-Type'] = 'application/json';
        }
        if ($idempotencyKey !== null && $idempotencyKey !== '') {
            $headers['Idempotency-Key'] = $idempotencyKey;
        }

        try {
            $res = ($this->transport)($method, $this->baseUrl . $path, $headers, $payload, $this->timeout);
        } catch (ApiError $e) {
            if ($last) {
                return [0.0, null, $e];
            }

            return [backoff($attempt), null, $e];
        } catch (\Throwable $e) {
            $wrapped = new ApiError(0, sprintf('calling %s %s: %s', $method, $path, $e->getMessage()), $path);
            if ($last) {
                return [0.0, null, $wrapped];
            }

            return [backoff($attempt), null, $wrapped];
        }

        $status = $res['status'];
        $raw = $res['body'];
        $respHeaders = $res['headers'];

        if ($status === 429 || $status >= 500) {
            $failure = parse_api_error($status, $path, $raw);
            if ($last) {
                return [0.0, null, $failure];
            }

            return [wait_for($respHeaders, $attempt), null, $failure];
        }

        if ($status >= 400) {
            return [0.0, null, parse_api_error($status, $path, $raw)];
        }

        if (!$expectJson || $raw === '') {
            return [0.0, null, null];
        }

        try {
            $decoded = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            return [0.0, null, new ApiError($status, sprintf('unreadable response from %s %s: %s', $method, $path, $e->getMessage()), $path)];
        }
        if (!is_array($decoded)) {
            return [0.0, null, new ApiError($status, sprintf('unreadable response from %s %s: not an object', $method, $path), $path)];
        }

        /** @var array<string, mixed> $decoded */
        return [0.0, $decoded, null];
    }

    /**
     * Verify the token. A 403 is accepted (key valid, missing org:read).
     */
    public function ping(): void
    {
        try {
            $this->request('GET', '/v1/usage');
        } catch (ApiError $err) {
            if ($err->statusCode === 403) {
                return;
            }
            throw $err;
        }
    }

    // -------------------------------------------------------------- Scenarios

    /** @param ScenarioInput|array<string, mixed> $data */
    public function createScenario(ScenarioInput|array $data, ?string $idempotencyKey = null): Scenario
    {
        $body = $data instanceof ScenarioInput ? $data->toArray() : $data;
        $out = $this->request('POST', '/v1/scenarios', $body, $idempotencyKey ?? new_idempotency_key());

        return Scenario::fromArray($out ?? []);
    }

    public function getScenario(string $scenarioId): Scenario
    {
        $out = $this->request('GET', '/v1/scenarios/' . rawurlencode($scenarioId));

        return Scenario::fromArray($out ?? []);
    }

    /** @param ScenarioInput|array<string, mixed> $data */
    public function updateScenario(string $scenarioId, ScenarioInput|array $data): Scenario
    {
        $body = $data instanceof ScenarioInput ? $data->toArray() : $data;
        $out = $this->request('PATCH', '/v1/scenarios/' . rawurlencode($scenarioId), $body);

        return Scenario::fromArray($out ?? []);
    }

    public function deleteScenario(string $scenarioId): void
    {
        $this->request('DELETE', '/v1/scenarios/' . rawurlencode($scenarioId), null, null, false);
    }

    /**
     * All scenarios, or those of one Space with $spaceId.
     *
     * @return list<Scenario>
     */
    public function listScenarios(?string $spaceId = null): array
    {
        return array_map(
            static fn (array $item): Scenario => Scenario::fromArray($item),
            $this->listPaged('/v1/scenarios', $spaceId !== null ? ['space_id' => $spaceId] : []),
        );
    }

    /** File a scenario in a Space, or take it out of its Space with null. */
    public function moveScenarioToSpace(string $scenarioId, ?string $spaceId): Scenario
    {
        $out = $this->request('PATCH', '/v1/scenarios/' . rawurlencode($scenarioId), ['spaceId' => $spaceId]);

        return Scenario::fromArray($out ?? []);
    }

    /** Make the last successful run the comparison baseline; returns its id. */
    public function setScenarioBaseline(string $scenarioId): string
    {
        $out = $this->request('POST', '/v1/scenarios/' . rawurlencode($scenarioId) . '/baseline');

        return (string) ($out['baselineRunId'] ?? '');
    }

    public function muteScenario(string $scenarioId, ?string $mutedUntil = null): void
    {
        $this->request(
            'POST',
            '/v1/scenarios/' . rawurlencode($scenarioId) . '/mute',
            ['mutedUntil' => $mutedUntil],
            null,
            false,
        );
    }

    // ------------------------------------------------------------------- Runs

    /**
     * Queue a run now. Poll listRuns() or getRun() for the verdict.
     *
     * @return array{ok?: bool, queued?: bool, jobId?: ?string}
     */
    public function runScenario(string $scenarioId): array
    {
        /** @var array{ok?: bool, queued?: bool, jobId?: ?string} $out */
        $out = $this->request('POST', '/v1/scenarios/' . rawurlencode($scenarioId) . '/run') ?? [];

        return $out;
    }

    /**
     * Runs, most recent first, across every page.
     *
     * @return list<Run>
     */
    public function listRuns(?string $scenarioId = null): array
    {
        return array_map(
            static fn (array $item): Run => Run::fromArray($item),
            $this->listPaged('/v1/runs', $scenarioId !== null ? ['scenarioId' => $scenarioId] : []),
        );
    }

    /** One run, its verdict and, on failure, a signed screenshot link. */
    public function getRun(string $runId): Run
    {
        return Run::fromArray($this->request('GET', '/v1/runs/' . rawurlencode($runId)) ?? []);
    }

    // -------------------------------------------------------------- Incidents

    /** @return list<Incident> */
    public function listIncidents(): array
    {
        return array_map(
            static fn (array $item): Incident => Incident::fromArray($item),
            $this->listPaged('/v1/incidents'),
        );
    }

    /** Resolve or reopen an incident, or write and publish its postmortem. */
    public function updateIncident(
        string $incidentId,
        ?string $status = null,
        ?string $postmortem = null,
        ?bool $publicPostmortem = null,
    ): Incident {
        $out = $this->request('PATCH', '/v1/incidents/' . rawurlencode($incidentId), omit_null([
            'status' => $status,
            'postmortem' => $postmortem,
            'publicPostmortem' => $publicPostmortem,
        ]));
        $item = $out['item'] ?? [];

        return Incident::fromArray(is_array($item) ? $item : []);
    }

    // ---------------------------------------------------------------- Members

    /** @return list<Member> */
    public function listMembers(): array
    {
        return array_map(
            static fn (array $item): Member => Member::fromArray($item),
            $this->listAll('/v1/members'),
        );
    }

    // ----------------------------------------------------------------- Spaces

    /** @return list<Space> */
    public function listSpaces(): array
    {
        return array_map(
            static fn (array $item): Space => Space::fromArray($item),
            $this->listAll('/v1/spaces'),
        );
    }

    /** @param 'client'|'site'|'application'|null $kind */
    public function createSpace(string $name, ?string $kind = null): Space
    {
        $out = $this->request('POST', '/v1/spaces', omit_null(['name' => $name, 'kind' => $kind]));

        return Space::fromArray($out ?? []);
    }

    /** One Space with the ids of its scenarios. */
    public function getSpace(string $spaceId): Space
    {
        return Space::fromArray($this->request('GET', '/v1/spaces/' . rawurlencode($spaceId)) ?? []);
    }

    /** @param 'client'|'site'|'application'|null $kind */
    public function updateSpace(string $spaceId, ?string $name = null, ?string $kind = null): Space
    {
        $out = $this->request('PATCH', '/v1/spaces/' . rawurlencode($spaceId), omit_null(['name' => $name, 'kind' => $kind]));

        return Space::fromArray($out ?? []);
    }

    /** Archive a Space. Its scenarios stay in the organization. */
    public function archiveSpace(string $spaceId): void
    {
        $this->request('DELETE', '/v1/spaces/' . rawurlencode($spaceId), null, null, false);
    }

    // ----------------------------------------------------------- Status pages

    /** @return list<StatusPage> */
    public function listStatusPages(): array
    {
        return array_map(
            static fn (array $item): StatusPage => StatusPage::fromArray($item),
            $this->listAll('/v1/status-pages'),
        );
    }

    /** Create the organization page, or a Space page with $spaceId. */
    public function createStatusPage(
        ?string $spaceId = null,
        ?string $slug = null,
        ?bool $public = null,
        ?string $idempotencyKey = null,
    ): StatusPage {
        $out = $this->request(
            'POST',
            '/v1/status-pages',
            omit_null(['spaceId' => $spaceId, 'slug' => $slug, 'public' => $public]),
            $idempotencyKey ?? new_idempotency_key(),
        );

        return StatusPage::fromArray($out ?? []);
    }

    public function getStatusPage(string $pageId): StatusPage
    {
        return StatusPage::fromArray($this->request('GET', '/v1/status-pages/' . rawurlencode($pageId)) ?? []);
    }

    /** Publish, unpublish or rename a status page. */
    public function updateStatusPage(string $pageId, ?bool $public = null, ?string $slug = null): StatusPage
    {
        $out = $this->request('PATCH', '/v1/status-pages/' . rawurlencode($pageId), omit_null(['public' => $public, 'slug' => $slug]));

        return StatusPage::fromArray($out ?? []);
    }

    // ------------------------------------------------------ Settings, account

    /** @return array<string, mixed> */
    public function getSettings(): array
    {
        return Fields::map($this->request('GET', '/v1/settings') ?? [], 'settings');
    }

    /**
     * Change the given settings only, keyed by their API names (alertEmails...).
     *
     * @param array<string, mixed> $changes
     * @return array<string, mixed>
     */
    public function updateSettings(array $changes): array
    {
        return Fields::map($this->request('PATCH', '/v1/settings', $changes) ?? [], 'settings');
    }

    /**
     * Organization (or the Space of a Space key), plan and quotas.
     *
     * @return array<string, mixed>
     */
    public function getAccount(): array
    {
        return $this->request('GET', '/v1/account') ?? [];
    }

    /**
     * Every SLA objective with its measured uptime and error budget.
     *
     * @return list<SlaStatus>
     */
    public function getSla(): array
    {
        return array_map(
            static fn (array $item): SlaStatus => SlaStatus::fromArray($item),
            $this->listAll('/v1/sla'),
        );
    }

    // ---------------------------------------------------- Maintenance windows

    /** @param MaintenanceWindowInput|array<string, mixed> $data */
    public function createMaintenanceWindow(MaintenanceWindowInput|array $data, ?string $idempotencyKey = null): MaintenanceWindow
    {
        $body = $data instanceof MaintenanceWindowInput ? $data->toArray() : $data;
        $out = $this->request('POST', '/v1/maintenance-windows', $body, $idempotencyKey ?? new_idempotency_key());

        return MaintenanceWindow::fromArray($out ?? []);
    }

    public function getMaintenanceWindow(string $windowId): MaintenanceWindow
    {
        $out = $this->request('GET', '/v1/maintenance-windows/' . rawurlencode($windowId));

        return MaintenanceWindow::fromArray($out ?? []);
    }

    public function deleteMaintenanceWindow(string $windowId): void
    {
        $this->request('DELETE', '/v1/maintenance-windows/' . rawurlencode($windowId), null, null, false);
    }

    /** @return list<MaintenanceWindow> */
    public function listMaintenanceWindows(): array
    {
        return array_map(
            static fn (array $item): MaintenanceWindow => MaintenanceWindow::fromArray($item),
            $this->listAll('/v1/maintenance-windows'),
        );
    }

    // --------------------------------------------------------------- Webhooks

    /** @param WebhookInput|array<string, mixed> $data */
    public function createWebhook(WebhookInput|array $data, ?string $idempotencyKey = null): Webhook
    {
        $body = $data instanceof WebhookInput ? $data->toArray() : $data;
        $out = $this->request('POST', '/v1/webhooks', $body, $idempotencyKey ?? new_idempotency_key());

        return Webhook::fromArray($out ?? []);
    }

    public function getWebhook(string $webhookId): Webhook
    {
        $out = $this->request('GET', '/v1/webhooks/' . rawurlencode($webhookId));

        return Webhook::fromArray($out ?? []);
    }

    public function deleteWebhook(string $webhookId): void
    {
        $this->request('DELETE', '/v1/webhooks/' . rawurlencode($webhookId), null, null, false);
    }

    /** @return list<Webhook> */
    public function listWebhooks(): array
    {
        return array_map(
            static fn (array $item): Webhook => Webhook::fromArray($item),
            $this->listAll('/v1/webhooks'),
        );
    }

    // ------------------------------------------------------------ SLA targets

    /** @param SlaTargetInput|array<string, mixed> $data */
    public function upsertSlaTarget(SlaTargetInput|array $data, ?string $idempotencyKey = null): SlaTarget
    {
        $body = $data instanceof SlaTargetInput ? $data->toArray() : $data;
        $out = $this->request('PUT', '/v1/sla-targets', $body, $idempotencyKey ?? new_idempotency_key());

        return SlaTarget::fromArray($out ?? []);
    }

    public function getSlaTarget(string $targetId): SlaTarget
    {
        $out = $this->request('GET', '/v1/sla-targets/' . rawurlencode($targetId));

        return SlaTarget::fromArray($out ?? []);
    }

    public function deleteSlaTarget(string $targetId): void
    {
        $this->request('DELETE', '/v1/sla-targets/' . rawurlencode($targetId), null, null, false);
    }

    /** @return list<SlaTarget> */
    public function listSlaTargets(): array
    {
        return array_map(
            static fn (array $item): SlaTarget => SlaTarget::fromArray($item),
            $this->listAll('/v1/sla-targets'),
        );
    }

    /**
     * Lists the API returns whole, without limit or cursor.
     *
     * @return list<array<string, mixed>>
     */
    private function listAll(string $path): array
    {
        $out = $this->request('GET', $path) ?? [];

        return self::rows($out['items'] ?? []);
    }

    /** @return list<array<string, mixed>> */
    private static function rows(mixed $batch): array
    {
        $items = [];
        if (is_array($batch)) {
            foreach ($batch as $row) {
                if (is_array($row)) {
                    /** @var array<string, mixed> $row */
                    $items[] = $row;
                }
            }
        }

        return $items;
    }

    /**
     * @param array<string, string> $filters
     * @return list<array<string, mixed>>
     */
    private function listPaged(string $base, array $filters = []): array
    {
        $items = [];
        $cursor = '';
        for ($page = 0; $page < self::MAX_PAGES; $page++) {
            $query = $filters + ['limit' => (string) self::PAGE_SIZE];
            if ($cursor !== '') {
                $query['cursor'] = $cursor;
            }
            $path = $base . '?' . http_build_query($query);
            $out = $this->request('GET', $path) ?? [];
            $batch = $out['items'] ?? [];
            if (is_array($batch)) {
                foreach ($batch as $row) {
                    if (is_array($row)) {
                        /** @var array<string, mixed> $row */
                        $items[] = $row;
                    }
                }
            }
            $next = $out['nextCursor'] ?? null;
            if ($next === null || $next === '') {
                return $items;
            }
            $cursor = (string) $next;
        }

        throw new ApiError(0, sprintf('pagination exceeded %d pages for %s', self::MAX_PAGES, $base), $base);
    }
}
