# CLAUDE.md

Read-only MCP server that explains the Doctrine model of a Symfony application to coding agents. Public package, MIT license.

## Rules

- **Standalone**: no `jul6art/*` package in `require`, none named outside of `src/Bridge/`.
- **The long-running process never boots the application**: one console command per request, so an answer is never stale.
- **Never a row of a table** in an answer, an error or a test snapshot. `NoRowTest` checks every tool: add a new one to it.
- **Never a write**. `explain` is off by default and keeps its three barriers, each tested without the two others.
- **Never let the reader believe that nothing writes a field**: only declared listeners are visible.
- A tool name, a field or an error code is a contract: changing one is a breaking change.
- Everything is in English. One intent per commit, [Conventional Commits](https://www.conventionalcommits.org/).

## Where things are

| Path | Content |
|---|---|
| `src/DoctrineMcpBundle.php` | at the root of the namespace: Symfony Flex looks nowhere else |
| `src/Tool/` | the catalog, the input, the answer, the registry |
| `src/Mapping/` | `MappingReader`, the only class that knows Doctrine's metadata, and our own model |
| `src/Query/`, `src/Schema/` | the tools about DQL, plans, migrations and the schema, and what the database writes by itself |
| `src/Runner/`, `src/Command/` | runs the console, and what it runs |
| `src/Mcp/` | the stdio server, the only place that knows `mcp/sdk` |
| `src/Bridge/<Package>/` | one bridge per optional package |

## Before a commit

`composer qa` must be green: php-cs-fixer, Rector, PHPStan at `level: max` without a baseline, PHPUnit.

## Good to know

- `IntegrationPass` stays in `TYPE_BEFORE_OPTIMIZATION`, priority 200. Below 100, the container opens the class of a bridge
  whose package is missing. Declare a bridge explicitly, never with `resource:`.
- MySQL and MariaDB put values of a row in a plan and in its errors: nothing of `explain` goes out without `PlanCleaner`.
- Get an entity manager through `Managers` or `FreshMetadata`: a persistent cache would describe an old mapping.
- `EXPLAIN ANALYZE` runs the query, even a `DELETE`. On PostgreSQL, a `WITH` can contain a `DELETE`.
- Do not add `symfony/flex` here: its recipes would write a `src/Kernel.php`.
