<?php
declare(strict_types=1);
date_default_timezone_set('Asia/Kolkata');
const LOAN_DAYS = 14;
const DAILY_FINE = 5;
function db(): PDO {
    static $pdo;
    if (!$pdo) {
        $name = getenv('LIBRARY_DB') ?: 'folio_library';
        if (!preg_match('/^[A-Za-z0-9_]+$/D', $name)) throw new RuntimeException('Invalid database name.');
        $pdo = new PDO('mysql:host='.(getenv('LIBRARY_HOST') ?: '127.0.0.1').';port='.(getenv('LIBRARY_PORT') ?: '3306').';dbname='.$name.';charset=utf8mb4', getenv('LIBRARY_USER') ?: 'root', getenv('LIBRARY_PASSWORD') ?: '', [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES=>false]);
    }
    return $pdo;
}
function query(string $sql, array $args=[]): PDOStatement {
    $q=db()->prepare($sql); $q->execute($args); return $q;
}
function h($v): string { return htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
function value(string $key): string { return trim(is_string($_POST[$key] ?? null) ? $_POST[$key] : ''); }
function go(string $path): void { header('Location: '.$path, true, 303); exit; }
function niceDate(string $date): string { return date('d M Y', strtotime($date)); }
function fine(array $loan): int {
    $end=new DateTimeImmutable($loan['returned_on'] ?? 'today');
    $due=new DateTimeImmutable($loan['due_on']);
    return max(0,(int)$due->diff($end)->format('%r%a')) * DAILY_FINE;
}
function catalog(string $filter='', string $genre=''): array {
    $sql='SELECT b.*, b.copies-(SELECT COUNT(*) FROM loans l WHERE l.book_id=b.id AND l.returned_on IS NULL) AS available FROM books b';
    $where=[]; $args=[];
    if ($filter!=='') { $where[]='(title LIKE ? OR author LIKE ? OR isbn LIKE ?)'; $args=array_fill(0,3,'%'.$filter.'%'); }
    if ($genre!=='') { $where[]='genre=?'; $args[]=$genre; }
    return query($sql.($where?' WHERE '.implode(' AND ', $where):'').' ORDER BY id DESC',$args)->fetchAll();
}
