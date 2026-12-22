# Folio Library Desk

A responsive library management mini project built with HTML, CSS, JavaScript, PHP sessions, PDO and MySQL-compatible InnoDB tables. XAMPP's MariaDB is supported. The home page, catalog, login, registration and About Us pages are public. Select Reader or Librarian when registering. Signing in opens the dashboard for the saved account type.

On the loopback PHP development server, both account types can register directly. Other environments require a matching LIBRARY_STAFF_CODE environment variable for librarian registration. Reader registration is open. To use two accounts in the same browser, choose **Sign in another tab** and enter the other credentials. Each login gets a separate HttpOnly session cookie. The tab parameter in a dashboard link selects that cookie. Duplicating an existing dashboard URL shares its sign-in. Visible dashboards and the catalog check for changes every five seconds.

## Run locally with Windows XAMPP

1. Start **MySQL** in the XAMPP Control Panel. If it already shows as running, continue.
2. Open PowerShell in this project folder. Initialize the database with the first command below, then start the local web server with the second.

   ```powershell
   C:\xampp\php\php.exe setup.php
   C:\xampp\php\php.exe demo.php
   C:\xampp\php\php.exe -S 127.0.0.1:8085 -t .
   ```

3. Open [Folio Library Desk](http://127.0.0.1:8085/). If the local server is already running, go directly to the link. Keep the server terminal open during use. Ctrl+C stops a server started in that terminal.
4. Select **Log in → Create an account**, register your name, email and password, then log in. **Remember my email** stores only the email address in a cookie for 30 days.

The initializer creates the database, tables and six sample books. You can rerun it safely. The defaults are database `folio_library`, host `127.0.0.1`, port `3306`, user `root`, and an empty password. For a different installation, set `LIBRARY_HOST`, `LIBRARY_PORT`, `LIBRARY_DB`, `LIBRARY_USER` and/or `LIBRARY_PASSWORD` in the PowerShell session before running both commands. Setup needs permission to create the target database and tables. PHP needs the pdo_mysql and mbstring extensions.

## Demonstrate the workflows

- **Home** shows live title, available-copy and on-loan counts, plus the four latest additions.
- **Book catalog** supports title, author and ISBN search, genre filtering, availability, and links to edit or delete a record.
- **Add book** creates a title with a unique ISBN and copy count. A title with loan history stays in the catalog. Try deletion with a new title before issuing it.
- **Issue book** checks out one available copy to a borrower using their name and member or student ID. Borrowers do not need staff accounts.
- **Return book** displays outstanding loans. Returning a copy restores availability and records the final charge.
- **Fine report** includes open and returned overdue loans. The default loan period is 14 days. Fines are ₹5 per calendar day after the due date, including the return day when late. Dates use Asia/Kolkata. On-time loans generate no fine.

## Structure and data

`index.php` handles page routing and rendering. `lib/actions.php` processes forms and circulation transactions. `lib/bootstrap.php` holds database access, policy settings and shared helpers. `assets/` contains the responsive stylesheet and client-side interactions. `setup.php` is the CLI-only database initializer.

The `readers` and `librarians` tables each store their own ID, name, email, password hash and role. The login form searches both tables. Registration checks both for duplicate email addresses. On upgrade, setup.php verifies every migrated account before retiring the legacy users table. Each loan links a title to its issuing librarian through `loans.issued_by`. Registered borrowers link through `loans.reader_id`, which stays empty for walk-ins. Reservations reference `readers.id`. The `setup_history` table records seed migrations. Availability is computed from total copies less outstanding loans. Issue operations lock the book row and returns lock the loan row to protect against repeated or concurrent submissions.

## Reader and librarian demo on localhost

The optional demo.php CLI command adds local fixtures once. Use it only in your development database. The shared demo password is FolioDemo!26. Keep the demo script and accounts off the hosted site.

- reader@folio.test has an overdue Alice in Wonderland checkout and a renewable Sherlock Holmes checkout. The initial Alice fine is ₹15 and grows by ₹5 per calendar day until return.
- guest@folio.test can join the waitlist for Alice. Use **Sign in another tab** for the second reader.
- librarian@folio.test can return Alice, open Reservations, and issue it to the next reader. For new issues choose a registered reader to associate the checkout with their account. Walk-in transactions have no linked inbox.
- The dashboard creates a daily notice for each overdue day, catching up missed days on the next visit. The fine report also lets staff send notices to all linked accounts. Repeated sends are safe. Delivery is in-app.
- Add book looks up an ISBN with Google Books and falls back to Open Library for metadata. Review the suggestions before saving. Read online uses the saved ISBN to check Google Books preview rights. Free alternate editions are linked for selected classics.

For local development the PHP built-in server uses XAMPP settings or explicit LIBRARY_* environment variables. The hosted configuration file is ignored for CLI and the built-in server.
