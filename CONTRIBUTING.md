# Contributing to OrganizED

Thank you for helping build **OrganizED**, the College of Education Local Student Government (CEDLSG) records and workflow system (CSC 106, adviser Elbert Moyon).
This guide explains how the team works together on the code and documents.

Read [STYLE_GUIDE.md](STYLE_GUIDE.md) first. It explains how code, pages and documents should look.

---

## 1. Who works on this
| Member | Role |
| --- | --- |
| Loraleigh M. Jovita | Team member |
| Kezziah Lierel L. Jarlos | Team member |
| Christian Jade E. Lapinid | Team member |

Adviser: Elbert Moyon. Client: the CEDLSG officers.

## 2. Get the project running locally

You need XAMPP (Apache, PHP and MySQL), Git and VS Code.

1. Clone the repository into XAMPP's web folder:
   ```
   cd C:\xampp\htdocs
   git clone <(https://github.com/Chrispy026/Organized-Lsg)> organized
   ```
2. Start **Apache** and **MySQL** in the XAMPP Control Panel.
3. Open phpMyAdmin (`http://localhost/phpmyadmin`) and import `database.sql`. It is safe to import again after updates.
4. Check `includes/config.php`. The XAMPP defaults (user `root`, empty password) work out of the box.
5. Open `http://localhost/organized/` in the browser.
6. Create the first admin with `setup_admin.php` if the page says no admin exists. Delete or protect that file afterwards.

## 3. Branching

The `main` branch always holds the working version that can be demonstrated. Nobody commits directly to `main`.

Create a branch for each piece of work:

| Type | Name pattern | Example |
| --- | --- | --- |
| New feature | `feature/<short-name>` | `feature/request-priority` |
| Bug fix | `fix/<short-name>` | `fix/report-access-check` |
| Documents | `docs/<short-name>` | `docs/style-guide` |

```
git checkout main
git pull
git checkout -b feature/request-priority
```

## 4. Making changes
1. Keep each branch focused on one thing.
2. Follow the [style guide](STYLE_GUIDE.md).
3. Test the page yourself with every role that should or should not have access (officer, executive, admin, and a visitor without login).
4. If you change the database, update `database.sql` so it still imports safely twice.
5. Never commit passwords, files from `uploads/`, or real student data.

## 5. Commit messages

Write a short, clear message in the present tense. Start with a type:

```
feat: add priority filter to the request list
fix: block non-Fiscal officers from the financial report
docs: add style guide and contributing guide
style: align footer icons
refactor: move priority helpers into includes/requests.php
```

```
git add .
git commit -m "feat: add priority filter to the request list"
git push -u origin feature/request-priority
```

## 6. Pull requests

1. Push your branch to GitHub.
2. On the repository page, click **Compare & pull request**.
3. Set the base branch to `main` and the compare branch to your branch.
4. Fill in the pull request description using the template below.
5. Click **Create pull request** and ask a teammate to review it.

### Pull request template
```
## What does this change?
(One or two sentences.)

## Why?
(Requirement ID such as FR-013, a bug, or a client suggestion.)

## How was it tested?
- [ ] Officer
- [ ] Executive (view-only)
- [ ] Admin
- [ ] Visitor (not signed in)
- [ ] Phone width

## Database changes?
- [ ] None
- [ ] Yes: `database.sql` updated and safe to import twice

## Screenshots
(Add images for any visible change. Do not show real student data.)
```

## 7. Reviewing a pull request
A reviewer checks:
- Does it do what the description says?
- Does it follow the [style guide](STYLE_GUIDE.md), especially prepared statements, `e()` escaping, CSRF and role checks?
- Does it work for every role, and is access refused for the roles that should not see it?
- Is `database.sql` still safe to import twice?
- Are there leftover test files, passwords or personal data?

Leave comments on specific lines. The author fixes the points and pushes again, and the pull request updates itself. When the reviewer approves, **merge** it, then delete the branch.

After a merge, everyone updates their copy:
```
git checkout main
git pull
```

## 8. Reporting bugs and suggestions
Open a GitHub **Issue** with:
- The page and the role you were signed in as.
- What you did, what you expected, and what happened.
- A screenshot with no real student data.

Client suggestions are also recorded as issues, so we can decide together what fits the time we have.

## 9. Documentation changes
Documents live in `docs/`. Edit them through a branch and a pull request like code. Keep requirement IDs consistent with the SRS.

## 10. Security
Do not post passwords, database dumps or real uploaded files anywhere in the repository, issues or pull requests. If you find a security problem, tell a teammate and the adviser directly instead of opening a public issue.

## 11. Conduct
Be respectful and constructive. Review the code, not the person. Ask when you are unsure.
