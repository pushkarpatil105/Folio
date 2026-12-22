<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require __DIR__.'/lib/bootstrap.php';
$name=getenv('LIBRARY_DB') ?: 'folio_library';
putenv('LIBRARY_DB='.$name);
if (!preg_match('/^[A-Za-z0-9_]+$/D',$name)) exit(1);
$server=new PDO('mysql:host='.(getenv('LIBRARY_HOST') ?: '127.0.0.1').';port='.(getenv('LIBRARY_PORT') ?: '3306'),getenv('LIBRARY_USER') ?: 'root',getenv('LIBRARY_PASSWORD') ?: '',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$server->exec("CREATE DATABASE IF NOT EXISTS `$name` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
$schema = file_get_contents(__DIR__.'/library-schema.sql');
db()->exec($schema);

// Upgrade pre-reader installations. All existing accounts were library staff.
function addColumn(string $table, string $column, string $definition): bool {
    $exists = query('SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name=? AND column_name=?', [$table,$column])->fetchColumn();
    if ($exists) return false;
    db()->exec("ALTER TABLE $table ADD COLUMN $column $definition");
    return true;
}
addColumn('books', 'edition', "VARCHAR(100) NOT NULL DEFAULT '' AFTER title");
addColumn('loans','reader_id','INT UNSIGNED NULL, ADD FOREIGN KEY (reader_id) REFERENCES readers(id)');
addColumn('loans','renewed','BOOLEAN NOT NULL DEFAULT FALSE');

$legacyAccounts = query("SELECT 1 FROM information_schema.tables
    WHERE table_schema=DATABASE() AND table_name='users'")->fetchColumn();
if ($legacyAccounts) {
    addColumn('users','role',"ENUM('reader','librarian') NOT NULL DEFAULT 'librarian'");
    foreach (['reader'=>'readers', 'librarian'=>'librarians'] as $role=>$table) {
        $key = query("SELECT constraint_name FROM information_schema.key_column_usage
            WHERE table_schema=DATABASE() AND table_name=? AND referenced_table_name='users' LIMIT 1",
            [$table])->fetchColumn();
        if ($key) {
            $quotedKey = str_replace(chr(96),chr(96).chr(96),$key);
            db()->exec("ALTER TABLE $table DROP FOREIGN KEY `$quotedKey`");
        }
        addColumn($table,'role',"ENUM('$role') NOT NULL DEFAULT '$role'");
        addColumn($table,'password_hash','VARCHAR(255) NULL');
        query("UPDATE $table p JOIN users u ON p.id=u.id AND u.role=?
               SET p.password_hash=u.password_hash WHERE p.password_hash IS NULL",[$role]);
        query("INSERT INTO $table (id,name,email,password_hash)
               SELECT u.id,u.name,u.email,u.password_hash FROM users u
               LEFT JOIN $table p ON p.id=u.id WHERE u.role=? AND p.id IS NULL",[$role]);
        if (!query("SELECT 1 FROM information_schema.statistics WHERE table_schema=DATABASE()
            AND table_name=? AND column_name='email' AND non_unique=0 AND seq_in_index=1",[$table])->fetchColumn()) {
            db()->exec("ALTER TABLE $table ADD UNIQUE KEY (email)");
        }
        db()->exec("ALTER TABLE $table MODIFY password_hash VARCHAR(255) NOT NULL,
                    MODIFY id INT UNSIGNED AUTO_INCREMENT");
    }
}

// Add the new constraint first. An interrupted upgrade can safely resume.
function linkAccount(string $table, string $column, string $target): void {
    $keys = query('SELECT referenced_table_name, constraint_name
                   FROM information_schema.key_column_usage
                   WHERE table_schema=DATABASE() AND table_name=? AND column_name=?
                   AND referenced_table_name IS NOT NULL',[$table,$column])->fetchAll(PDO::FETCH_KEY_PAIR);
    if (!isset($keys[$target])) {
        db()->exec("ALTER TABLE $table ADD FOREIGN KEY ($column) REFERENCES $target(id)");
    }
    if (isset($keys['users'])) {
        $oldKey = str_replace('`','``',$keys['users']);
        db()->exec("ALTER TABLE $table DROP FOREIGN KEY `$oldKey`");
    }
}
linkAccount('loans','issued_by','librarians');
linkAccount('loans','reader_id','readers');
linkAccount('reservations','reader_id','readers');
if ($legacyAccounts) {
    // Only retire the old copy after matching every original field, including the hash.
    $matches = query("SELECT COUNT(*) FROM users u JOIN
        (SELECT id,name,email,password_hash,role FROM readers UNION ALL
         SELECT id,name,email,password_hash,role FROM librarians) a
        ON a.id=u.id AND a.role=u.role AND BINARY a.email=BINARY u.email
        AND BINARY a.name=BINARY u.name AND BINARY a.password_hash=BINARY u.password_hash")->fetchColumn();
    if ((int)$matches !== (int)query('SELECT COUNT(*) FROM users')->fetchColumn()) {
        throw new RuntimeException('Account migration incomplete. Original accounts retained.');
    }
    db()->exec('DROP TABLE users');
}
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
foreach (KNOWN_EDITIONS as $isbn=>$edition) {
    query("UPDATE books SET edition=? WHERE isbn=? AND edition=''",[$edition,(string)$isbn]);
}
db()->commit();
echo "Folio database ready.\n";
