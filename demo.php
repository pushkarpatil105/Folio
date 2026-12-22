<?php
if (PHP_SAPI !== 'cli') exit;
require __DIR__.'/lib/bootstrap.php';
require __DIR__.'/lib/circulation.php';
if (getenv('LIBRARY_HOST') && getenv('LIBRARY_HOST') !== '127.0.0.1') exit('Local demo only.');
db()->beginTransaction();
if (query('INSERT IGNORE INTO setup_history VALUES (20261212)')->rowCount()) {
    foreach (['librarian','reader','guest'] as $role) {
        $ids[$role]=createAccount('Demo '.ucfirst($role),$role.'@folio.test',
            'FolioDemo!26',$role==='librarian'?'librarian':'reader');
    }
    $books=[
        ['Alice in Wonderland','Lewis Carroll','Fiction','9780141439761',-3],
        ['The Adventures of Sherlock Holmes','Arthur Conan Doyle','Mystery','9780141034355',7]
    ];
    foreach ($books as [$title,$author,$genre,$isbn,$offset]) {
        $book=query('SELECT id FROM books WHERE isbn=?',[$isbn])->fetchColumn();
        if ($book) continue;
        query('INSERT INTO books(title,author,genre,isbn,copies,edition) VALUES(?,?,?,?,1,?)',[$title,$author,$genre,$isbn,KNOWN_EDITIONS[$isbn]]);
        $due=(new DateTimeImmutable('today'))->modify("$offset days");
        query('INSERT INTO loans(book_id,issued_by,reader_id,borrower,member_ref,issued_on,due_on) VALUES(?,?,?,?,?,?,?)',
            [db()->lastInsertId(),$ids['librarian'],$ids['reader'],'Demo Reader','R-'.$ids['reader'],$due->modify('-14 days')->format('Y-m-d'),$due->format('Y-m-d')]);
    }
    dailyNotices((int)$ids['reader']);
}
db()->commit();
echo "Local demo ready.";
