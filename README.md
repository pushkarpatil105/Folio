# Folio Library Desk

A responsive library management mini project built with HTML, CSS, JavaScript, PHP sessions, PDO and MySQL-compatible InnoDB tables. XAMPP's MariaDB is supported. The home page, catalog, login, registration and About Us pages are public. For this local coursework demo, every registered account is a librarian with access to the shared collection and borrower records.

## Run locally with Windows XAMPP

1. Start **MySQL** in the XAMPP Control Panel. If it already shows as running, continue.
2. Open PowerShell in this project folder. Initialize the database with the first command below, then start the local web server with the second.

   ```powershell
   C:\xampp\php\php.exe setup.php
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

Each row in `loans` references one `books.id` and one issuing librarian in `users.id`. One title and one librarian can each have many loans. The `setup_history` table records the sample data migration. Availability is computed from total copies less outstanding loans. Issue operations lock the book row and returns lock the loan row to protect against repeated or concurrent submissions.
