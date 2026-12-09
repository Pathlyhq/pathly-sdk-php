# Changelog

## [0.3.0](https://github.com/Pathlyhq/pathly-sdk-php/compare/v0.2.0...v0.3.0) (2026-12-09)


### Features

* runs, incidents, Spaces, status pages, settings, account, members and SLA (0.2.0) ([86f82d8](https://github.com/Pathlyhq/pathly-sdk-php/commit/86f82d86c7f1b43c94169459f514940b8719d0de))


### Miscellaneous Chores

* publish Pathly integration package ([120d04b](https://github.com/Pathlyhq/pathly-sdk-php/commit/120d04ba6e81613a1913596b77f6020d2f765d14))

## 0.2.0 — 2026-12-09

### Added

- Runs: `runScenario`, `listRuns($scenarioId)`, `getRun` (verdict and signed screenshot link of the failed step).
- Incidents: `listIncidents`, `updateIncident` (resolve, reopen, write and publish the postmortem).
- Spaces: `createSpace`, `getSpace`, `updateSpace`, `archiveSpace`, `listSpaces`.
- Status pages: `createStatusPage`, `getStatusPage`, `updateStatusPage`, `listStatusPages`.
- Settings (`getSettings`, `updateSettings`), account (`getAccount`), members (`listMembers`), measured SLA (`getSla`), `setScenarioBaseline`.
- `spaceId` on `Scenario` and `ScenarioInput`, `listScenarios($spaceId)` and `moveScenarioToSpace` (pathly#256).
- Contract tests: the SDK runs against a server simulated from the API OpenAPI contract.

### Fixed

- An empty request body is sent as a JSON object (`{}`), not a list.
- `listWebhooks`, `listMaintenanceWindows` and `listSlaTargets` no longer send `limit` and `cursor`, which these routes do not take.

### Changed

- Package author is now Pathly.

## 0.1.1 — 2026-09-26

- `ScenarioInput::$httpChain` for Chain hops (`httpChain` on `/v1/scenarios`).

## 0.1.0 — 2026-09-23

- First publish: PHP client (`pathlyhq/sdk`) for Pathly monitoring HTTP
  scenarios, webhooks, maintenance windows and SLA targets.
- `Idempotency-Key` on creates, retries (`Retry-After`, max 4, 90 s cap).
- `ping()` via `GET /v1/usage` (403 accepted).
- PHP 8.1+, `ext-json` only.
