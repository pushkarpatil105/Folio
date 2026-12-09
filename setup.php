<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require __DIR__.'/lib/bootstrap.php';
$name=getenv('LIBRARY_DB') ?: 'folio_library';
if (!preg_match('/^[A-Za-z0-9_]+$/D',$name)) exit(1);
$server=new PDO('mysql:host='.(getenv('LIBRARY_HOST') ?: '127.0.0.1').';port='.(getenv('LIBRARY_PORT') ?: '3306'),getenv('LIBRARY_USER') ?: 'root',getenv('LIBRARY_PASSWORD') ?: '',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$server->exec("CREATE DATABASE IF NOT EXISTS `$name` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
db()->exec('CREATE TABLE IF NOT EXISTS users (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, name VARCHAR(100) NOT NULL, email VARCHAR(190) NOT NULL UNIQUE, password_hash VARCHAR(255) NOT NULL) ENGINE=InnoDB');
db()->exec('CREATE TABLE IF NOT EXISTS books (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, title VARCHAR(180) NOT NULL, author VARCHAR(120) NOT NULL, genre VARCHAR(60) NOT NULL, isbn VARCHAR(13) NOT NULL UNIQUE, copies INT UNSIGNED NOT NULL) ENGINE=InnoDB');
db()->exec('CREATE TABLE IF NOT EXISTS loans (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, book_id INT UNSIGNED NOT NULL, issued_by INT UNSIGNED NOT NULL, borrower VARCHAR(100) NOT NULL, member_ref VARCHAR(80) NOT NULL, issued_on DATE NOT NULL, due_on DATE NOT NULL, returned_on DATE NULL, FOREIGN KEY(book_id) REFERENCES books(id), FOREIGN KEY(issued_by) REFERENCES users(id), INDEX(book_id,returned_on)) ENGINE=InnoDB');
db()->exec('CREATE TABLE IF NOT EXISTS setup_history (version INT PRIMARY KEY) ENGINE=InnoDB');
db()->beginTransaction();
if (query('INSERT IGNORE INTO setup_history VALUES (1)')->rowCount()) {
    foreach ([
        ['A Room of One’s Own','Virginia Woolf','Essays','9780156787338',2],
        ['The Time Machine','H. G. Wells','Science fiction','9780141439976',3],
        ['Little Women','Louisa May Alcott','Fiction','9780147514011',2],
        ['The Secret Garden','Frances Hodgson Burnett','Fiction','9780141321066',4],
        ['Walden','Henry David Thoreau','Nature','9780140390445',3],
        ['Pride and Prejudice','Jane Austen','Fiction','9780141439518',4],
    ] as $book) query('INSERT INTO books(title,author,genre,isbn,copies) VALUES(?,?,?,?,?)',$book);
}
db()->commit();
echo "Folio database ready.\n";
