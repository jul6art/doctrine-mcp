# Contributing to `jul6art/doctrine-mcp`

Read the [README](../README.md) first: it says what this project is for.

## Before you open anything

* **Bug**: open an [issue](https://github.com/jul6art/doctrine-mcp/issues/new/choose) with the smallest case that shows it.
* **New tool, option or panel**: open an issue first. It is cheaper to discuss before the code than after.
* **Security problem**: do not open an issue. Follow [SECURITY.md](SECURITY.md).

## Setting up

```bash
git clone https://github.com/jul6art/doctrine-mcp.git
cd doctrine-mcp
composer install
```

You need PHP **^8.4** and Composer 2.

## The quality gate

```bash
composer qa
```

| Step | What it is | Fix it with |
| --- | --- | --- |
| `cs-check` | php-cs-fixer | `composer cs` |
| `rector-check` | Rector | `composer rector` |
| `phpstan` | PHPStan at `level: max` | by hand |
| `test` | PHPUnit | by hand |

The CI adds two things your machine does not check: the `lowest` dependency set, and the `standalone` job.

## House rules

1. **The package works alone.** Nothing of `jul6art/*` in `require`. A pull request that breaks the `standalone` job is refused.
2. **Optional code lives in `src/Bridge/<Package>/`**, is declared explicitly as a service, and is removed by `IntegrationPass` when its package is not there. The core never names it.
3. **The long-running process never boots the application.** It runs one console command per request.
4. **Whatever the application produced is untrusted**: it goes in `untrusted_data`, bounded, with its secrets removed.
5. **A tool name, a field or an error code is a contract.** Changing one is a breaking change.
6. **`level: max`, and no baseline.**

## Pull requests

* One subject per pull request, with the [template](pull_request_template.md) filled in.
* Commit messages follow [Conventional Commits](https://www.conventionalcommits.org/).
* The README changes in the same pull request as what it describes.
* A bug fix comes with the test that fails without it.

## Code of conduct

Participation is covered by our [Code of Conduct](CODE_OF_CONDUCT.md).

## License

Contributions are accepted under the [MIT license](../LICENSE) that covers this repository.
