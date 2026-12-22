<?php
declare(strict_types=1);
date_default_timezone_set('Asia/Kolkata');
const LOAN_DAYS = 14;
const DAILY_FINE = 5;
const RENEW_DAYS = 7;
// Edition labels refer to the ISBN's publication, not the work's first release.
const KNOWN_EDITIONS = [
    '9780156787338' => 'Harvest edition · Harcourt Brace Jovanovich',
    '9780141439976' => 'Penguin Classics · 2005',
    '9780147514011' => 'Deluxe hardcover · 2014',
    '9780141321066' => 'Puffin Classics · 2008',
    '9780140390445' => 'Penguin Classics · 1984',
    '9780141439518' => 'Penguin Classics · 2002',
    '9780735211292' => 'Avery hardcover · 2018',
    '9780141439761' => 'Penguin Classics · 2003',
    '9780141034355' => 'Penguin Classics · 2008',
];
const STAFF_PAGES = ['add','edit','delete','issue','return','fines','queue'];
const READER_PAGES = ['dashboard','reserve','cancel','renew'];
function localRegistration(): bool {
    return PHP_SAPI === 'cli-server' && in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1','::1'], true);
}
function db(): PDO {
    static $pdo;
    if (!$pdo) {
        $settings = [];
        $file = __DIR__.'/database.local.php';
        if (PHP_SAPI !== 'cli-server' && PHP_SAPI !== 'cli' && getenv('LIBRARY_DB') === false && is_file($file)) {
            $settings = require $file;
        }
        $setting = static function (string $key, string $default) use ($settings): string {
            $value = getenv($key);
            return $value === false ? ($settings[$key] ?? $default) : $value;
        };
        $name = $setting('LIBRARY_DB', 'folio_library');
        $host = $setting('LIBRARY_HOST', '127.0.0.1');
        $port = $setting('LIBRARY_PORT', '3306');
        $pdo = new PDO(
            "mysql:host=$host;port=$port;dbname=$name;charset=utf8mb4",
            $setting('LIBRARY_USER', 'root'),
            $setting('LIBRARY_PASSWORD', ''),
            [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES=>false]
        );
    }
    return $pdo;
}
function query(string $sql, array $args=[]): PDOStatement {
    $q=db()->prepare($sql); $q->execute($args); return $q;
}
function accountByEmail(string $email): array|false {
    return query('SELECT id,name,password_hash,role FROM readers WHERE email=?
                  UNION ALL SELECT id,name,password_hash,role FROM librarians WHERE email=?',
                  [$email,$email])->fetch();
}

function createAccount(string $name, string $email, string $password, string $role): int {
    $table = match ($role) {
        'reader' => 'readers',
        'librarian' => 'librarians',
    };
    $hash = password_hash($password,PASSWORD_DEFAULT);
    // Serialize registration across both tables so one email has one login.
    $lock = 'folio.signup.'.substr(hash('sha256',db()->query('SELECT DATABASE()')->fetchColumn()),0,40);
    if (!query('SELECT GET_LOCK(?, 5)',[$lock])->fetchColumn()) {
        throw new DomainException('Registration is busy. Please try again.');
    }
    try {
        if (accountByEmail($email)) throw new DomainException('This email already has an account.');
        query("INSERT INTO $table(name,email,password_hash) VALUES(?,?,?)",[$name,$email,$hash]);
        return (int)db()->lastInsertId();
    } finally {
        query('SELECT RELEASE_LOCK(?)',[$lock]);
    }
}
function h($v): string { return htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
function editionLabel(array $book): string {
    if ($book['edition'] === '') return '';
    return '<small class="edition">'.h($book['edition']).'</small>';
}
function value(string $key): string { return trim(is_string($_POST[$key] ?? null) ? $_POST[$key] : ''); }
function go(string $path): void {
    header('Location: '.$path.tabQuery(), true, 303);
    exit;
}
function niceDate(string $date): string { return date('d M Y', strtotime($date)); }
function fine(array $loan): int {
    $end=new DateTimeImmutable($loan['returned_on'] ?? 'today');
    $due=new DateTimeImmutable($loan['due_on']);
    return max(0,(int)$due->diff($end)->format('%r%a')) * DAILY_FINE;
}
function catalog(string $filter='', string $genre=''): array {
    $sql='SELECT b.*, (SELECT COUNT(*) FROM reservations WHERE book_id=b.id) AS waiting, b.copies-(SELECT COUNT(*) FROM loans l WHERE l.book_id=b.id AND l.returned_on IS NULL) AS available FROM books b';
    $where=[]; $args=[];
    // Each term can match a different field, e.g. "Little Women 2014".
    foreach (preg_split('/\s+/u', trim($filter), 32, PREG_SPLIT_NO_EMPTY) ?: [] as $term) {
        $where[] = "CONCAT_WS(' ',title,edition,author,isbn) LIKE ? ESCAPE '!'";
        $args[] = '%'.strtr($term, ['!'=>'!!','%'=>'!%','_'=>'!_']).'%';
    }
    if ($genre!=='') { $where[]='genre=?'; $args[]=$genre; }
    return query($sql.($where?' WHERE '.implode(' AND ', $where):'').' ORDER BY id DESC',$args)->fetchAll();
}
