# Pathly PHP SDK

**English** · [Français](README.fr.md) · [Español](README.es.md)


[![Powered by Pathly](https://img.shields.io/badge/Powered%20by-Pathly-0B5FFF?style=flat-square)](https://pathlyhq.com/en?utm_source=github&utm_medium=readme&utm_campaign=pathly-sdk-php)
[![Website](https://img.shields.io/badge/Website-pathlyhq.com-111827?style=flat-square)](https://pathlyhq.com/en?utm_source=github&utm_medium=readme&utm_campaign=pathly-sdk-php)
[![API docs](https://img.shields.io/badge/API-developers-2563eb?style=flat-square)](https://pathlyhq.com/en/developers?utm_source=github&utm_medium=readme&utm_campaign=pathly-sdk-php)
[![Start free](https://img.shields.io/badge/Solo-start%20free-16a34a?style=flat-square)](https://pathlyhq.com/en/login?mode=signup&utm_source=github&utm_medium=readme&utm_campaign=pathly-sdk-php)
[![Checkout verified by Pathly](https://pathlyhq.com/api/v1/badge/pathlyhq.com.svg)](https://pathlyhq.com/en?src=badge&utm_source=github-readme&utm_medium=readme&utm_campaign=pathly-sdk-php)

**See also:** [AttackScout](https://attackscout.com/?utm_source=github-readme&utm_medium=readme&utm_campaign=pathly-sdk-php), a free external security audit of any website.

**To use this SDK, you need an API key. Get your free API key by signing up here: [https://pathlyhq.com/en/login?mode=signup&utm_source=github&utm_medium=readme&utm_campaign=signup_cta](https://pathlyhq.com/en/login?mode=signup&utm_source=github&utm_medium=readme&utm_campaign=signup_cta).**

> **Get started in one click.** Create a free account on [Pathly](https://pathlyhq.com/en?utm_source=github&utm_medium=readme&utm_campaign=pathly-sdk-php) ([sign up](https://pathlyhq.com/en/login?mode=signup&utm_source=github&utm_medium=readme&utm_campaign=signup_cta)), create an API key in the console, then export `PATHLY_API_TOKEN`. This project is the official bridge to [Pathly monitoring](https://pathlyhq.com/en?utm_source=github&utm_medium=readme&utm_campaign=pathly-sdk-php) — real-browser and HTTP checks for checkout, login and availability, with data hosted in the EU. Full API reference: [pathlyhq.com/en/developers](https://pathlyhq.com/en/developers?utm_source=github&utm_medium=readme&utm_campaign=pathly-sdk-php).

**Guides:** [Pathly with PHP SDK](https://pathlyhq.com/en/developers/sdk-php?utm_source=github&utm_medium=readme&utm_campaign=pathly-sdk-php) · [Try a Flow on your own site, no account needed](https://pathlyhq.com/en/try-flow?utm_source=github&utm_medium=readme&utm_campaign=pathly-sdk-php)

Official PHP client for the [Pathly](https://pathlyhq.com/en?utm_source=github&utm_medium=readme&utm_campaign=pathly-sdk-php) public `/v1` API.
Automate [Pathly monitoring](https://pathlyhq.com/en?utm_source=github&utm_medium=readme&utm_campaign=pathly-sdk-php) from Laravel, Symfony or plain
PHP: HTTP scenarios, runs, incidents, Spaces, status pages, SLA objectives and
their measure, settings, account, members, maintenance windows and signed webhooks.

- Product: [pathlyhq.com](https://pathlyhq.com/en?utm_source=github&utm_medium=readme&utm_campaign=pathly-sdk-php)
- Developers (EN): [pathlyhq.com/en/developers](https://pathlyhq.com/en/developers?utm_source=github&utm_medium=readme&utm_campaign=pathly-sdk-php)
- Developers (FR): [pathlyhq.com/fr/developers](https://pathlyhq.com/fr/developers?utm_source=github&utm_medium=readme&utm_campaign=pathly-sdk-php)
- API host: `https://api.pathlyhq.com`

```bash
composer require pathlyhq/sdk
export PATHLY_API_TOKEN="sp_…"
```

```php
<?php
use Pathly\Client;
use Pathly\ScenarioInput;
use Pathly\SlaTargetInput;

$client = new Client(); // reads PATHLY_API_TOKEN

// One Space per client, site or application.
$space = $client->createSpace('Acme Shop', 'client');

$scenario = $client->createScenario(new ScenarioInput(
    name: 'Checkout',
    url: 'https://shop.example.com/cart',
    intervalSec: 300,
    expectText: 'Your cart',
    spaceId: $space->id,
));

// Run it now, then read the verdict.
$client->runScenario($scenario->id);
$latest = $client->listRuns($scenario->id)[0] ?? null;
echo $latest?->status, ' ', $latest?->latencyMs, PHP_EOL;

// Close an incident with a public postmortem.
foreach ($client->listIncidents() as $incident) {
    if ($incident->status === 'open') {
        $client->updateIncident(
            $incident->id,
            status: 'resolved',
            postmortem: 'CDN cache purged, checkout back at 14:05.',
            publicPostmortem: true,
        );
        break;
    }
}

// Publish the status page of the Space.
$page = $client->createStatusPage(spaceId: $space->id);
$client->updateStatusPage($page->id, public: true);

// SLA objective, then its measured uptime and error budget.
$client->upsertSlaTarget(new SlaTargetInput(objectivePct: 99.9, windowDays: 30, monitorId: $scenario->id));
print_r($client->getSla());

// Plan, quotas, settings and members.
$account = $client->getAccount();
echo $account['plan']['name'], PHP_EOL;
$client->updateSettings(['alertEmails' => ['ops@example.com']]);
echo count($client->listMembers()), ' members', PHP_EOL;
```

## Why Pathly monitoring

[Pathly](https://pathlyhq.com/en?utm_source=github&utm_medium=readme&utm_campaign=pathly-sdk-php) is EU-hosted synthetic monitoring. This Composer
package (`pathlyhq/sdk`) is the PHP twin of the TypeScript, Python and Go SDKs
documented on [pathlyhq.com/en/developers](https://pathlyhq.com/en/developers?utm_source=github&utm_medium=readme&utm_campaign=pathly-sdk-php)
and [pathlyhq.com/fr/developers](https://pathlyhq.com/fr/developers?utm_source=github&utm_medium=readme&utm_campaign=pathly-sdk-php).

| Need | Link |
|---|---|
| Product overview | [pathlyhq.com](https://pathlyhq.com/en?utm_source=github&utm_medium=readme&utm_campaign=pathly-sdk-php) |
| API & SDK docs (EN) | [pathlyhq.com/en/developers](https://pathlyhq.com/en/developers?utm_source=github&utm_medium=readme&utm_campaign=pathly-sdk-php) |
| API & SDK docs (FR) | [pathlyhq.com/fr/developers](https://pathlyhq.com/fr/developers?utm_source=github&utm_medium=readme&utm_campaign=pathly-sdk-php) |
| Pathly monitoring | [pathlyhq.com](https://pathlyhq.com/en?utm_source=github&utm_medium=readme&utm_campaign=pathly-sdk-php) |

## Authentication

| Variable | Purpose |
|---|---|
| `PATHLY_API_TOKEN` | Organization API key (`sp_` prefix). Required. |
| `PATHLY_API_URL` | API base. Defaults to `https://api.pathlyhq.com`. |

Never hard-code the token. Prefer the environment or a secret store.

`Client::ping()` calls `GET /v1/usage` and **accepts HTTP 403**: the key is
valid but lacks `org:read`. Scopes: `scenarios:*`, `runs:read`,
`runs:trigger`, `incidents:*`, `org:*` (Spaces, settings, account), `status:*`,
`members:read`, `alerting:*`, `maintenance:*`, `sla:*` — see [pathlyhq.com/en/developers](https://pathlyhq.com/en/developers?utm_source=github&utm_medium=readme&utm_campaign=pathly-sdk-php).

## Resources

| Resource | Methods |
|---|---|
| Scenario (HTTP) | `createScenario`, `getScenario`, `updateScenario`, `deleteScenario`, `listScenarios($spaceId)`, `moveScenarioToSpace`, `muteScenario`, `setScenarioBaseline` |
| Run | `runScenario`, `listRuns($scenarioId)`, `getRun` (signed screenshot link of a failed step) |
| Incident | `listIncidents`, `updateIncident` (resolve, reopen, postmortem, publish) |
| Space | `createSpace`, `getSpace`, `updateSpace`, `archiveSpace`, `listSpaces` |
| Status page | `createStatusPage`, `getStatusPage`, `updateStatusPage`, `listStatusPages` |
| SLA | `getSla` (measured), `upsertSlaTarget` (PUT), `getSlaTarget`, `deleteSlaTarget`, `listSlaTargets` |
| Settings | `getSettings`, `updateSettings` |
| Account | `getAccount` (organization, plan, quotas) |
| Member | `listMembers` (read only) |
| Maintenance window | `createMaintenanceWindow`, `getMaintenanceWindow`, `deleteMaintenanceWindow`, `listMaintenanceWindows` |
| Webhook | `createWebhook`, `getWebhook`, `deleteWebhook`, `listWebhooks` |

`Run` and `Incident` keep the whole API row (snake_case) in `$raw`.

Browser journeys are created in the [Pathly](https://pathlyhq.com/en?utm_source=github&utm_medium=readme&utm_campaign=pathly-sdk-php) console. This
SDK manages **HTTP** [Pathly monitoring](https://pathlyhq.com/en?utm_source=github&utm_medium=readme&utm_campaign=pathly-sdk-php) scenarios only.

The webhook **secret** is returned once at creation. Store it in a vault. The
API never returns the destination URL on read, only `urlFingerprint`.

## Behavior

- Creates send an `Idempotency-Key` (auto-generated UUID unless you pass one).
- HTTP 429 and 5xx honour `Retry-After` (capped at 90 seconds, four attempts).
- HTTP 404 raises `NotFoundError` (`Pathly\is_not_found($err)` helper).
- Runtime: PHP 8.1+, `ext-json` only (no Guzzle required).
- Tests run the client against a server simulated from the API OpenAPI contract
  (`tests/fixtures/openapi.json`): a call the contract does not describe fails CI.

## Development

```bash
composer install
composer test
# or: vendor/bin/phpunit --coverage-text
```

Coverage is required at **100%**.

Examples: [examples/](./examples/). API reference:
[pathlyhq.com/en/developers](https://pathlyhq.com/en/developers?utm_source=github&utm_medium=readme&utm_campaign=pathly-sdk-php)
· [pathlyhq.com/fr/developers](https://pathlyhq.com/fr/developers?utm_source=github&utm_medium=readme&utm_campaign=pathly-sdk-php).

## Related packages

| Package | Role |
|---|---|
| [pathly-sdk-go](https://github.com/pathlyhq/pathly-sdk-go) | Go |
| [pathly-sdk-typescript](https://github.com/pathlyhq/pathly-sdk-typescript) | `@pathlyhq/sdk` |
| [pathly-sdk-python](https://github.com/pathlyhq/pathly-sdk-python) | `pathly` |
| [terraform-provider-pathly](https://github.com/Pathlyhq/terraform-provider-pathly) | Terraform |
| [Pathly](https://pathlyhq.com/en?utm_source=github&utm_medium=readme&utm_campaign=pathly-sdk-php) | [Pathly monitoring](https://pathlyhq.com/en?utm_source=github&utm_medium=readme&utm_campaign=pathly-sdk-php) product |

## About Pathly

[Pathly](https://pathlyhq.com/en?utm_source=github&utm_medium=readme&utm_campaign=pathly-sdk-php) is synthetic monitoring for agencies and e-commerce: replay the customer journey, catch broken checkouts before your clients call, and keep evidence (screenshot, step, runbook) ready for the invoice. Product: [pathlyhq.com](https://pathlyhq.com/en?utm_source=github&utm_medium=readme&utm_campaign=pathly-sdk-php) · Developers: [pathlyhq.com/en/developers](https://pathlyhq.com/en/developers?utm_source=github&utm_medium=readme&utm_campaign=pathly-sdk-php) · Status & pricing: [pathlyhq.com/en/pricing](https://pathlyhq.com/en/pricing?utm_source=github&utm_medium=readme&utm_campaign=pathly-sdk-php).

## Author

| | |
|---|---|
| **Company** | Pathly |
| **Author** | Pathly |

See [AUTHORS](AUTHORS). Homepage: [pathlyhq.com](https://pathlyhq.com/en?utm_source=github&utm_medium=readme&utm_campaign=pathly-sdk-php).

## License

Apache-2.0
