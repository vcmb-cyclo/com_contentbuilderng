# ContentBuilder NG

Community-maintained **Joomla 6 rewrite** of ContentBuilder, originally developed by Crosstec. The original project is no longer maintained.

Build searchable data lists, front-end forms and Joomla article views from internal storage, an existing database table or a compatible BreezingForms source. ContentBuilder NG uses native Joomla 6 APIs, MVC, permissions and asset management.

> ⚠️ **This is NOT an official Crosstec project.**  
> All trademarks and original copyrights remain the property of their respective owners.

---

## Features

- Searchable, filterable, sortable and paginated lists, with configurable columns.
- Front-end record creation and editing, Joomla group permissions and access to a user's own records.
- Customizable list, detail, edit and email templates, with links between records and Joomla articles.
- Internal storage and existing MySQL/MariaDB tables; CSV, XLSX and XLS imports and spreadsheet exports.
- Signed previews, drag-and-drop reordering, custom record states, ratings and statistics.
- JSON API for reading and updating records, subject to authentication and view permissions.

See the [user documentation](docs/en/index.md) for configuration and examples.

## Requirements

| Requirement | Support |
|---|---|
| Joomla | 6.x; the Backward Compatibility plugin is not required |
| PHP 8.3 | Supported for production |
| PHP 8.4 | Supported for production; recommended development and deployment target |
| PHP 8.5 | Experimental. Compatibility with Joomla 6 is pending validation. |
| Database | MySQL or MariaDB compatible with Joomla 6 |

BreezingForms is required only for views that use it as their data source. Installation and migration require database permissions to create and alter tables.

---

## Project Status

🚧 Developed on a **best-effort basis**.  
Only published stable packages from **[GitHub Releases](https://github.com/vcmb-cyclo/com_contentbuilderng/releases)** should be considered suitable for production use. Development branches and source archives are not supported releases.

## Download and installation

1. Open [GitHub Releases](https://github.com/vcmb-cyclo/com_contentbuilderng/releases/latest).
2. Download the release asset named `com_contentbuilderng-<version>.zip`.
3. Back up the Joomla site and database before an update or migration.
4. Install the package through Joomla's extension installer.
5. Configure a view, its permissions and the corresponding Joomla menu item.

The automatically generated **Source code (zip)** archive is not an installable Joomla package. See the [installation guide](docs/en/installation.md) and [getting started guide](docs/en/getting-started.md).

---

## Documentation

- **[Documentation utilisateur en français](docs/fr/index.md)**
- **[English user documentation](docs/en/index.md)**
- **[Administrator Migration Guide](MIGRATION_GUIDE.md)**
- **[Testing Guide](TESTING.md)**

---

## Contributing

Bug reports, feature proposals and pull requests are welcome. Before
contributing, read the **[contribution guidelines](CONTRIBUTING.md)** and the
**[code of conduct](CODE_OF_CONDUCT.md)**.

Use the repository issue forms for bugs and feature requests. Security issues
must be reported privately as described in the **[security policy](SECURITY.md)**.

## Code quality and testing

The component's own PHP code is analysed with **PHPStan 2.x at level 9**, using [the project configuration](phpstan.neon.dist). Third-party libraries and `vendor/` are outside the analysis scope. The [baseline](phpstan-baseline.neon) currently contains three targeted exclusions for unused constructor parameters required by Joomla's router factory; it is not empty.

The [Test and Build Package workflow](.github/workflows/build-package.yml) runs:

- PHP syntax checks, PHPUnit tests and coverage reporting on PHP 8.4.
- PHPStan, PSR-12 checks and CSS linting.
- XML, translation, dependency and package validation.
- Fresh installation, update and migration smoke tests on Joomla 6 with MySQL.

Additional workflows run [Psalm taint analysis](.github/workflows/psalm.yml), [Semgrep](.github/workflows/semgrep.yml), [Trivy](.github/workflows/trivy.yml) and [CodeQL](.github/workflows/codeql.yml). Automated checks complement manual Joomla UI testing; Playwright is not currently part of the committed CI workflows.

For local commands and test setup, see [CONTRIBUTING.md](CONTRIBUTING.md) and [TESTING.md](TESTING.md).

---

## Migration Notes

The component installer performs all supported database, extension, plugin and menu migrations automatically. Do not uninstall the legacy component before installing the ContentBuilder NG package.

For the complete operational procedure — backups, validation, DB Repair, rollback and known pitfalls — see the **[Administrator Migration Guide](MIGRATION_GUIDE.md)**.

Manual SQL is not required during a normal migration. It is reserved for diagnosed table collisions or recovery after a failed migration.

---

## Frontend access and previews

- New storage wizard views initially grant frontend access only to groups that can manage ContentBuilder NG and to Super Users. Configure the view permissions before sharing it. Reusing an existing view preserves its permissions.
- Treat signed preview links as private. Anyone with a valid link to a writable preview can save records until it expires, even without signing in.
- Joomla controls the visibility of article titles and authors. Set the article and category access levels separately. A view restricted to the user's own records does not hide article metadata in Joomla listings.
- Replace older wizard menu items pointing directly to a storage with menu items targeting the corresponding view.

---

## License

ContentBuilder NG is licensed under the
**[GNU General Public License version 2 or later](LICENSE)**
(`GPL-2.0-or-later`).

---

## Disclaimer

This software is provided **"as is"**, without warranty of any kind.  
The maintainers make no guarantees regarding correctness, stability, security, or fitness for any particular purpose, and accept no liability for damages or data loss arising from its use.
