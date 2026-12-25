# Release Notes for Polls

## 1.0.1 - 2026-12-25

### Fixed
- The README now says a user who is not an admin needs two permissions: "Create, edit and delete polls" and Craft's own "Access Polls". Before, it named only the first, and with only that one ticked every Polls page answered 403 Forbidden.
- The vote tests can now run on MySQL, MariaDB or PostgreSQL as well as SQLite (set `URGESTA_TEST_DSN`).

## 1.0.0 - 2026-12-24

### Added
- Initial release.
- Polls as their own element type, with a question, 2 to 10 answers, one answer or several, open and close dates, and a results setting (always, after voting, after closing, never).
- Votes stored as counts, plus a keyed hash of a random browser token to stop repeat votes. No IP address, user id or user agent is stored.
- `craft.polls.poll()`, `craft.polls.state()` and `craft.polls.render()` for Twig.
- Control panel pages to list, create and edit polls, and a permission to manage them.
- The ready-made poll is accessible: real radio buttons or checkboxes with labels, a fieldset and legend, results with the numbers in text beside a progress bar, and a status area for messages. `craft.polls.render(poll, { ajax: true })` adds an optional script that votes without a reload.
- A refused vote from a plain form returns to the page with the reason shown. Ajax replies carry the results when the setting lets the voter see them.
- Results with bars in the control panel, and a CSV download of the counts.
- GraphQL query `urgestaPolls` and the schema component "View polls and their results".
