<?php
declare(strict_types=1);

function queueRows(?int $reader = null, int $bookId = 0): array {
    $sql = 'SELECT r.*, u.name, u.email, b.title, b.edition, b.isbn,
        b.copies - (SELECT COUNT(*) FROM loans l WHERE l.book_id=r.book_id AND l.returned_on IS NULL) AS available,
        (SELECT COUNT(*) FROM reservations t WHERE t.book_id=r.book_id AND t.id<=r.id) AS position_no
        FROM reservations r JOIN books b ON b.id=r.book_id JOIN readers u ON u.id=r.reader_id';
    if ($reader !== null) return query($sql.' WHERE r.reader_id=? ORDER BY r.id',[$reader])->fetchAll();
    if ($bookId) return query($sql.' WHERE r.book_id=? ORDER BY r.id',[$bookId])->fetchAll();
    return query($sql.' ORDER BY r.id')->fetchAll();
}

function readerAction(string $page, int $reader): void {
    $bookId = (int)value('book_id');
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $book = query('SELECT * FROM books WHERE id=? FOR UPDATE', [$bookId])->fetch();
        if (!$book) throw new DomainException('Book unavailable.');
        $loan = query('SELECT * FROM loans WHERE reader_id=? AND book_id=? AND returned_on IS NULL FOR UPDATE', [$reader,$bookId])->fetch();
        if ($page === 'renew') {
            if (!$loan || $loan['id'] != value('loan_id')) throw new DomainException('Select your current loan.');
            if ($loan['renewed'] || fine($loan)) throw new DomainException('Renewal requires an on-time loan that has not already been extended.');
            if (query('SELECT id FROM reservations WHERE book_id=? LIMIT 1',[$bookId])->fetch()) throw new DomainException('Another reader has reserved this book.');
            $due = (new DateTimeImmutable($loan['due_on']))->modify('+'.RENEW_DAYS.' days')->format('Y-m-d');
            query('UPDATE loans SET renewed=1,due_on=? WHERE id=?', [$due,$loan['id']]);
            $message = 'Renewed until '.niceDate($due).'.';
        } elseif ($page === 'reserve') {
            if ($loan) throw new DomainException('You already have this book on loan.');
            if (query('SELECT id FROM reservations WHERE reader_id=? AND book_id=?',[$reader,$bookId])->fetch()) throw new DomainException('You already reserved this title.');
            query('INSERT INTO reservations(book_id,reader_id) VALUES (?,?)',[$bookId,$reader]);
            $message = 'Reservation confirmed for '.$book['title'].'.';
        } else {
            query('DELETE FROM reservations WHERE book_id=? AND reader_id=?',[$bookId,$reader]);
            $message = 'Reservation cancelled.';
        }
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
    $_SESSION['flash'] = $message;
    go('?page=dashboard');
}

function issueBook(array $book, int $available): string {
    $reader = (int)value('reader_id');
    if ($available < 1) throw new DomainException('All copies of this title are on loan.');
    $queue = query('SELECT reader_id FROM reservations WHERE book_id=? ORDER BY id',[$book['id']])->fetchAll(PDO::FETCH_COLUMN);
    $position = array_search($reader, array_map('intval',$queue), true);
    if (count($queue) >= $available && ($position === false || $position >= $available)) {
        throw new DomainException('Available copies are held for readers ahead in the queue.');
    }
    if ($reader) {
        $borrower = query('SELECT name FROM readers WHERE id=?',[$reader])->fetchColumn();
        if (!$borrower) throw new DomainException('Select a registered reader.');
        if (query('SELECT id FROM loans WHERE book_id=? AND reader_id=? AND returned_on IS NULL',[$book['id'],$reader])->fetch()) {
            throw new DomainException('This reader already has a copy.');
        }
        $member = 'R-'.$reader;
        query('DELETE FROM reservations WHERE book_id=? AND reader_id=?',[$book['id'],$reader]);
    } else {
        [$borrower,$member] = fields(['borrower'=>100,'member_ref'=>80]);
    }
    query('INSERT INTO loans(book_id,issued_by,reader_id,borrower,member_ref,issued_on,due_on) VALUES(?,?,?,?,?,?,?)',
        [$book['id'],$_SESSION['user']['id'],$reader ?: null,$borrower,$member,date('Y-m-d'),date('Y-m-d',strtotime('+'.LOAN_DAYS.' days'))]);
    return 'Book issued to '.$borrower.'.';
}

// One dated inbox entry per overdue day, including days the site was offline.
function dailyNotices(?int $reader = null): int {
    $today = date('Y-m-d');
    $sql = 'SELECT l.id,l.due_on,l.returned_on,MAX(n.notice_date) AS last_sent
            FROM loans l LEFT JOIN fine_notices n ON n.loan_id=l.id
            WHERE l.reader_id IS NOT NULL AND l.due_on < COALESCE(l.returned_on,?)';
    $args = [$today];
    if ($reader !== null) {
        $sql .= ' AND l.reader_id=?';
        $args[] = $reader;
    }
    $count = 0;
    foreach (query($sql.' GROUP BY l.id,l.due_on,l.returned_on',$args)->fetchAll() as $row) {
        $date = new DateTimeImmutable($row['last_sent'] ?? $row['due_on']);
        $end = new DateTimeImmutable($row['returned_on'] ?? $today);
        while ($date < $end) {
            $date = $date->modify('+1 day');
            $day = $date->format('Y-m-d');
            $amount = fine(['due_on'=>$row['due_on'],'returned_on'=>$day]);
            $count += query('INSERT INTO fine_notices(loan_id,notice_date,amount) VALUES(?,?,?) ON DUPLICATE KEY UPDATE amount=VALUES(amount)',[$row['id'],$day,$amount])->rowCount();
        }
    }
    return $count;
}
