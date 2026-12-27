# ContentBuilder NG

Community-maintained **Joomla 6 rewrite** of ContentBuilder, originally developed by Crosstec. The original project is no longer maintained.

ContentBuilder NG has been fully refactored for native Joomla 6 support: deprecated APIs removed, MVC restructured, user interface modernised, and new features added (Preview mode, drag-and-drop reordering, API endpoint, …).

> ⚠️ **This is NOT an official Crosstec project.**  
> All trademarks and original copyrights remain the property of their respective owners.

---

## Compatibility

| | |
|---|---|
| Joomla | 6.x — tested with and without the Backward Compatibility plugin |
| PHP 8.3 | Supported for production |
| PHP 8.4 | Supported for production; recommended development and deployment target |
| PHP 8.5 | Experimental. Compatibility with Joomla 6 is pending validation. |

---

## Project Status

🚧 Developed on a **best-effort basis**.  
Only **GitHub Releases** should be considered stable and suitable for production use.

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

## Download

1. Go to the **Releases** section
2. Select the latest version
3. Download the release asset named `com_contentbuilderng-<version>.zip`
4. Install via the Joomla Extension Manager

> The automatically generated GitHub **Source code (zip)** archive is a development snapshot, not an installable Joomla package.

---

## License

ContentBuilder NG is licensed under the
**[GNU General Public License version 2 or later](LICENSE)**
(`GPL-2.0-or-later`).

---

## Disclaimer

This software is provided **"as is"**, without warranty of any kind.  
The maintainers make no guarantees regarding correctness, stability, security, or fitness for any particular purpose, and accept no liability for damages or data loss arising from its use.
