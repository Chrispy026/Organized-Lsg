# PHP explained for C++ programmers

Every example below comes from the OrganizED code.

## 1. The biggest difference: how a PHP program RUNS

In C++ you compile once, and `main()` runs one time while you use the program.

In PHP there is no compile step, and **the script runs from top to bottom once for every page request, then ends**. All its variables are destroyed.

Imagine `main()` being called again every time a user clicks a link, with fresh, empty memory each time. That is why we need `$_SESSION`: it is the only way to carry data (like "user 5 is logged in") from one run to the next.

```
Browser asks for dashboard.php  ->  PHP runs dashboard.php top to bottom  ->  sends HTML back  ->  program ENDS
```

## 2. Variables and `$`

| PHP | C++ idea |
|---|---|
| `$name = "Ana";` | `auto name = "Ana";` – no type written, the type is decided at runtime (dynamic typing) |
| `$` | Just marks "this is a variable". It is part of the name, like a prefix. |
| `$x = 5; $x = "hello";` | Allowed – the same variable can change type |
| `const MAX = 10;` | `const int MAX = 10;` |
| `.` | string `+`.  `"a" . "b"` is `"ab"`. (`+` is only for numbers) |
| `//` and `/* */` | Same comments as C++ |
| `;` ends a line, `{ }` blocks, `if/else/for/while` | Same as C++ |
| `&&`, `||`, `!` | Same as C++ |
| `===` / `!==` | "Equal in value AND type". Use this by default. |
| `==` | Loose equal: converts types first (`"5" == 5` is true). Surprising, so avoid. |

There is no `delete`, no pointers and no manual memory. PHP frees memory itself.

## 3. What does `$_` mean? (`$_POST`, `$_GET`, `$_SESSION`, `$_FILES`, `$_SERVER`)

The `$` is the normal variable mark. The `_POST` after it is the name. Names starting with `_` are the **superglobals**: built-in variables that PHP creates and fills in **before your code starts**.

- They are **global and visible everywhere** (even inside functions) with no `extern` or passing needed.
- Each one is an **array of key -> value pairs**, like `std::map<std::string, std::string>`.

| Superglobal | Filled with | C++ idea |
|---|---|---|
| `$_POST` | Form fields sent with `method="post"` | `map` of the form fields. `$_POST['email']` is `post["email"]` |
| `$_GET` | Things after `?` in the URL (`documents.php?q=budget`) | `map` of URL parameters |
| `$_FILES` | Uploaded file info (name, tmp_name, size, error) | a `map` describing the upload |
| `$_SERVER` | Info about the request, e.g. `$_SERVER['REQUEST_METHOD']` is `"GET"` or `"POST"` | a `map` of request info |
| `$_SESSION` | Data kept **on the server between runs** for one visitor | a global `map` that is **saved to disk and reloaded** next run |

From `login.php`:

```php
$email = strtolower(trim($_POST['email'] ?? ''));
```
C++ version of the same idea:
```cpp
std::string email = post.count("email") ? post["email"] : "";   // ?? part
email = trim(email);                                             // trim(): remove spaces
email = to_lower(email);                                         // strtolower()
```

`session_start()` is the line that **loads** `$_SESSION` from disk. Without it, `$_SESSION` stays empty. That is why `auth.php` calls it first.

## 4. Arrays are maps (and vectors) in one

```php
$list  = ['Draft', 'Approved'];            // like std::vector<string>:   $list[0] is "Draft"
$user  = ['name' => 'Ana', 'age' => 20];   // like std::map<string, ...>: $user['name']
```
- `=>` means "key points to value". In C++ it looks like `{"name", "Ana"}`.
- `$row['email']` is how every database row comes back: a map of column name -> value.

## 5. Loops

```php
foreach ($committees as $c) { ... }          // for (auto c : committees)
foreach ($user as $key => $value) { ... }    // for (auto& [key, value] : user)
```

## 6. Functions

```php
function e($value): string { ... }                          // std::string e(auto value)
function require_login(PDO $pdo): array { ... }             // Map require_login(PDO& pdo)
function get_flash(): ?array { ... }                        // std::optional<Map> get_flash()
function redirect(string $url): void { ... }                // void redirect(std::string url)
```
- `: string` / `: array` / `: void` after the `)` is the **return type**, written at the end.
- `?array` means "an array **or null**" (like `std::optional`).
- Types are optional but make bugs easier to find.
- `$x ?? 'default'` is the **null-coalescing operator**: "use `$x` if it exists and isn't null, otherwise `'default'`".
  It also does not crash if an array key is missing (C++ `map[key]` would insert a new entry; `at()` would throw).
- `?:` (e.g. `$doc ?: null`) means "if the value is falsy, use the right side".

**Scope:** a function can NOT see the variables of the code outside it (same as C++), except the superglobals (`$_POST`, `$_SESSION` ...). That is why we pass `$pdo` into functions.

## 7. Objects: `->` and `::`

```php
$stmt = $pdo->prepare('SELECT ...');   // pdo is an object. -> calls a method (C++: pdo->prepare or pdo.prepare)
$stmt->execute([...]);
PDO::FETCH_ASSOC                        // :: is the same scope operator as in C++ (a constant of class PDO)
```
`new PDO(...)` creates an object, like `new` in C++, but you never `delete` it.

## 8. HTML mixed with PHP (this is the unusual part)

A `.php` file is **plain HTML by default**. Code only runs between `<?php ... ?>`.
Think of everything outside the tags as one big `cout << "<html>..."`.

```php
<h1>Welcome, <?= e($user['full_name']) ?></h1>
```
`<?= x ?>` is shorthand for `<?php echo x; ?>`. `echo` is PHP's `cout <<`.

```php
<?php foreach ($committees as $c): ?>
    <option value="<?= e($c['id']) ?>"><?= e($c['name']) ?></option>
<?php endforeach; ?>
```
This **repeats the HTML inside** once per committee, a loop whose body is HTML. The `:` and `endforeach` are an alternative to `{ }` that is easier to read between HTML tags.

## 9. `require`, `exit`, `redirect`

| PHP | C++ idea |
|---|---|
| `require 'file.php';` | `#include "file.h"` – but it runs at runtime and pastes the file in right there |
| `exit;` / `exit('message');` | `std::exit(0);` – stop the script now (and print the message) |
| `header('Location: x.php');` | Tells the browser "go to this other page". We call `exit` right after. |
| `__DIR__` | The folder this file is in |

## 10. Database (PDO) in C++ terms

```php
$stmt = $pdo->prepare('SELECT * FROM users WHERE email = :email');   // 1. compile the SQL with a hole
$stmt->execute([':email' => $email]);                                  // 2. fill the hole and run
$user = $stmt->fetch();                                                // 3. read ONE row (map) or false
$all  = $stmt->fetchAll();                                             //    or ALL rows (vector of maps)
```
`:email` is a **placeholder** (like `?` in `printf` formats, but safe). The value travels separately from the SQL text, so it can never be treated as SQL code. That is what stops **SQL injection**.

## 11. `try / catch`

```php
try { ... } catch (Throwable $e) { ... }     // same as  try { } catch (...) { }  in C++
```

## 12. Quick "what does this line do?" table

| Line | Meaning |
|---|---|
| `$_SESSION['user_id'] = 5;` | Remember "this visitor is user 5" for later runs |
| `unset($x)` | Delete the variable / array entry |
| `isset($x)` / `empty($x)` | Does it exist and is not null / is it empty or 0 or "" |
| `(int)$_GET['id']` | Cast to int, like `(int)x` in C++ – turns `"5abc"` into 5, text into 0 |
| `in_array($x, $list, true)` | Is `$x` in the list? (`std::find`); `true` = strict compare |
| `implode(', ', $list)` | Join into one string with separators |
| `count($arr)` | `arr.size()` |
| `strlen`, `mb_strlen` | Length of a string (`mb_` counts characters correctly for non-English text) |
| `password_hash()` / `password_verify()` | Scramble a password one-way / check a typed password against the scramble |
| `bin2hex(random_bytes(16))` | 32 random hex characters (for secret tokens and file names) |
| `htmlspecialchars()` (our `e()`) | Change `<` into `&lt;` so user text can't become HTML/JavaScript |

## 13. JavaScript in C++ terms

| JavaScript | C++ idea |
|---|---|
| `const x = 5;` / `let y = 5;` | `const auto` / `auto` |
| `function (event) { ... }` | a lambda `[](auto event){ ... }` |
| `element.addEventListener("click", fn)` | "register a callback": when the click happens, call `fn` (like a signal/slot or an event handler) |
| `document.getElementById("login-form")` | find one element in the page tree (the DOM) |
| `document.querySelectorAll(".form-box")` | find all elements matching a CSS selector (a list) |
| `!==` | strict "not equal" |

The big difference from PHP: **JavaScript runs in the user's browser; PHP runs on the server.** PHP builds the page first, then JavaScript can change it after it arrives.

## 14. New in the Requests module (and one gotcha)

| Code | Meaning (C++ idea) |
|---|---|
| `function ($m) use ($name) { ... }` | A lambda with a capture list: `use` is the `[name]` in `[name](auto m){ ... }` |
| `global $old;` inside a function | Read a variable from the top-level script, like `extern` |
| `$cond ? 'a' : 'b'` | The same ternary operator as C++ |
| `compact('a', 'b')` | Builds `['a' => $a, 'b' => $b]` from variables with those names |
| `$stmt->rowCount()` | How many rows an UPDATE/DELETE changed (`1` = the claim worked) |
| `random_int(0, 31)` | A secure random number (unlike `rand()`), used for reference numbers |
| `catch (PDOException $e)` and `$e->getCode()` | `catch (const DbError& e)` and `e.code()`. `'23000'` means "duplicate or constraint violation" |
| `UPDATE ... WHERE assigned_to IS NULL` | An *atomic* claim: the database lets only one of two simultaneous clicks win (like a mutex around the check-and-set) |

**GOTCHA: `?>` inside a `//` comment.** In PHP a one-line comment ends at the end of the line OR at a closing `?>` tag, whichever comes first. If you write

```php
// print it with <?= $x ?>
function helper() { ... }
```

PHP leaves PHP mode at the `?>`, and everything after it, including `function helper()`, is treated as plain HTML. The result is "Call to undefined function". Never write the closing tag inside a comment.
