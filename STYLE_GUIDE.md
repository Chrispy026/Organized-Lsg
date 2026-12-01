# OrganizED Style Guide

Coding, writing and design conventions for **OrganizED**, the College of Education Local Student Government (CEDLSG) records and workflow system.
Course: CSC 106 · Adviser: Elbert Moyon · Team: Loraleigh M. Jovita, Kezziah Lierel L. Jarlos, Christian Jade E. Lapinid

Follow this guide so the code, the pages and the documents look like one team wrote them.

---

## 1. Project structure

| Location | What goes there |
| --- | --- |
| Project root (`*.php`) | One file per page (`dashboard.php`, `requests.php`, `reports.php`, ...) |
| `includes/` | Shared code: `config.php`, `auth.php`, `header.php`, `footer.php`, `planner.php`, `documents.php`, `requests.php` |
| `style.css`, `theme.css` | Styles. `theme.css` loads after `style.css`, so put new look-and-feel rules in `theme.css` |
| `script.js` | Small browser scripts shared by all pages |
| `uploads/` | Uploaded files only. Blocked from direct web access. Never commit real uploads |
| `database.sql` | The database. Must be safe to import again (`IF NOT EXISTS`, `INSERT IGNORE`) |
| `docs/` | Project documents (SRS, worksheets, prototype) |

Rule of thumb: one page = one file; anything used by two or more pages moves into `includes/`.

## 2. PHP conventions

### Naming
- Files: lowercase with underscores (`request_view.php`, `admin_accounts.php`).
- Functions and variables: `snake_case` for functions (`can_access_document()`), `$camelCase` for page variables (`$isAdmin`, `$catCounts`).
- Constants: `UPPER_SNAKE_CASE` (`REQUEST_STATUSES`, `MAX_UPLOAD_BYTES`).
- Database tables and columns: lowercase `snake_case`, plural table names (`requests`, `attendance_records`).

### Every page follows the same order
1. Header comment: what the page does, who may use it, which requirement it covers (for example `FR-013`).
2. `require` config, auth and any helper files.
3. Access check (`require_login()`, `require_admin()`, `require_editor()` or `deny_page()`).
4. Handle form submissions (POST) and finish with a redirect.
5. Load the data for the page.
6. Print the HTML (`header.php`, page body, `footer.php`).

### Security rules (never skip these)
- **Database:** always use PDO prepared statements. Never put user input directly into an SQL string.
  - Use a different placeholder name each time (`:q1`, `:q2`), because the same name cannot repeat in one query.
- **Output:** print every user-supplied value with `e()` (HTML escaping).
- **Forms:** every POST form includes `csrf_field()`, and the handler calls `csrf_check()`.
- **Passwords:** `password_hash()` and `password_verify()` only. Never store or log a plain password.
- **Roles:** check the role on the server in every page. Hiding a menu link is not security.
- **Uploads:** check the extension against the allow-list, keep the 10 MB limit, store under a random name, and serve through `document_download.php`.
- **Student privacy:** personal data (name, program, year level) is shown only to the assigned officer or an admin. The public tracking page shows no personal data.
- **Logging:** log important actions with `log_activity()`. Log reference numbers, never student names.

### Page flow
- After a successful POST, call `flash()` then `redirect()` (Post/Redirect/Get) so refreshing does not resubmit the form.
- Wrap changes that touch more than one table in a transaction (`beginTransaction`, `commit`, `rollBack`).
- Validate against fixed lists (programs, categories, statuses, priorities) with `in_array(..., true)`.

### Comments
- Explain **why**, not what the next line obviously does.
- Keep the header comment of each file up to date when its behavior changes.
- Reference the requirement ID (FR-xxx, NFR-xxx, BR-xxx) where a rule comes from the SRS.

### Formatting
- 4 spaces for indentation, no tabs.
- Opening brace on the same line: `if (...) {`.
- One statement per line. Keep lines under about 120 characters where practical.
- Use `<?= e($value) ?>` for printing inside HTML.
- Dates are stored as `YYYY-MM-DD`. The timezone is `Asia/Manila`. Money is shown with `money()` in PHP pesos.

## 3. Database conventions
- Every table has `id INT AUTO_INCREMENT PRIMARY KEY`.
- Use `ENUM` only for short fixed lists that rarely change (statuses, priorities). Use a lookup table for lists the client may change (`committees`).
- Add a foreign key for every link between tables.
- New columns go in an idempotent block: `ALTER TABLE ... ADD COLUMN IF NOT EXISTS ...`.
- Add new seed data with `INSERT IGNORE` so re-importing never duplicates it.
- Never delete history rows (`request_history`, `activity_log`). They are the audit trail.

## 4. HTML and CSS conventions

### Colors
| Use | Color |
| --- | --- |
| Primary (midnight blue) | `#0b1f4b` |
| Accent (sky blue) | `#87ceeb` |
| Input borders | `#4a5d85` (2 px, so fields stay visible) |
| Hover ring | `var(--ring)` (a soft bubble shape around buttons and links) |

Status colors: use the existing badge classes (`req-submitted`, `prio-high`, ...). Do not use color alone to carry meaning. Always print the word as well.

### Typography
- Body: Poppins. Wordmark and main headings: Montserrat 800.
- Use rem or em for text sizes so users can zoom.

### Look and feel
- Glass (blurred, semi-transparent) sidebar and top bar over the campus background.
- Buttons and links show a bubble ring on hover and focus.
- Cards and tables use rounded corners and a light shadow.
- Pages are wrapped in `<main class="page">` and use one `<h1>`.

### Accessibility and responsiveness
- Every input has a `<label for="...">`.
- Images and icons that carry meaning have text alternatives. Decorative icons use `aria-hidden="true"`.
- Error and success messages use `role="alert"` or the shared `render_flash()`.
- Keyboard users must be able to reach every control, and focus must be visible.
- Layouts must work at phone width. The sidebar becomes a Menu button below 900 px.
- Tables use `data-label` on cells so they stack readably on small screens.
- Reports must print cleanly (hide controls with `no-print`).

### Cache busting
`style.css`, `theme.css` and `script.js` are linked with `?v=filemtime`, so browsers load changes automatically. Keep that pattern when adding new asset files.

## 5. Writing style (interface text and documents)
- Plain, friendly English. Short sentences. Address the user as "you".
- Buttons are verbs: **Save priority**, **Upload document**, **Generate**.
- Error messages say what went wrong and how to fix it: "Choose a valid period (the start date must not be after the end date)."
- Use the same terms everywhere: *request* (student), *officer*, *executive*, *committee*, *document*, *status*.
- Dates in the interface: `YYYY-MM-DD` or `Month D, YYYY`. Be consistent within a page.
- Never show real student data in screenshots or examples. Use made-up names.

## 6. Documentation style
- Documents are written in Markdown (`.md`) or Word (`.docx`) as the worksheet requires.
- Start each document with a title, purpose, authors and date.
- Use numbered headings. Use tables for comparisons and lists for steps.
- Cite requirement IDs (FR-001 to FR-027, NFR-001 to NFR-011, BR-001 to BR-010) instead of copying their text.
- Keep file names clear: `LW5_Formal_SRS.docx`, `STYLE_GUIDE.md`, `CONTRIBUTING.md`.

## 7. Checklist before you commit
- [ ] The page works for every role that can open it, and is refused for those who cannot.
- [ ] All SQL uses prepared statements. All output uses `e()`.
- [ ] Forms have CSRF protection and labels.
- [ ] No PHP warnings or notices on the page.
- [ ] It looks right at phone width.
- [ ] `database.sql` is still safe to import twice.
- [ ] No passwords, real uploads or personal data are included.
