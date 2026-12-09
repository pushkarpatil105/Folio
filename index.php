<?php
declare(strict_types=1);
require __DIR__.'/lib/bootstrap.php';
require __DIR__.'/lib/actions.php';
session_start(['cookie_httponly'=>true,'cookie_samesite'=>'Lax','use_strict_mode'=>true,'cookie_secure'=>!empty($_SERVER['HTTPS'])]);
$_SESSION['csrf'] ??= bin2hex(random_bytes(32));
$pages=['home'=>'Overview','catalog'=>'Book catalog','add'=>'Add book','edit'=>'Edit book','delete'=>'Delete book','issue'=>'Issue book','return'=>'Return book','fines'=>'Fine report','about'=>'About Folio','login'=>'Log in','register'=>'Create account','logout'=>'Log out'];
$page=is_string($_GET['page'] ?? null)?$_GET['page']:'home';
if (!isset($pages[$page])) { http_response_code(404); $page='missing'; }
$user=$_SESSION['user'] ?? null;
if (!$user && in_array($page,['add','edit','delete','issue','return','fines','logout'],true)) {
    $_SESSION['next']=in_array($page,['edit','delete','logout'],true)?'catalog':$page;
    if ($page==='issue' && !empty($_GET['id'])) $_SESSION['next'].='&id='.(int)$_GET['id'];
    $_SESSION['flash']='Log in to access the library desk.'; go('?page=login');
}
$flash=$_SESSION['flash'] ?? ''; unset($_SESSION['flash']); $error='';
function csrf(): void { echo '<input type="hidden" name="csrf" value="'.h($_SESSION['csrf']).'">'; }
function inputField(string $key,string $label,int $max,string $type='text',$default='',string $attrs=''): void {
    $v=$type==='password'?'':($_POST[$key] ?? $default);
    echo '<label>'.h($label).'<input required type="'.h($type).'" name="'.h($key).'" maxlength="'.$max.'" value="'.h(is_scalar($v)?$v:'').'" '.$attrs.'></label>';
}
function symbol(string $key): string {
    $icons=['home'=>'M3 3h7v7H3z M14 3h7v7h-7z M3 14h7v7H3z M14 14h7v7h-7z','catalog'=>'M3 4h4v16H3z M10 4h4v16h-4z M16 5l3-1 4 15-3 1z','add'=>'M4 3h13v7 M4 3v17h11 M16 16h7 M19.5 12.5v7','issue'=>'M3 4h12v5 M3 4v16h12v-5 M10 12h11l-4-4 M21 12l-4 4','return'=>'M20 5v8a5 5 0 0 1-5 5H5 M9 14l-4 4 4 4','fines'=>'M5 3h14v18l-3-2-4 2-4-2-3 2z M8 8h8 M8 12h8 M8 16h4','about'=>'M12 21a9 9 0 1 0 0-18 9 9 0 0 0 0 18z M12 11v6 M12 7v1','book'=>'M12 6C8 3 5 4 2 4v14c4-1 7 0 10 2 3-2 6-3 10-2V4c-3 0-6-1-10 2z M12 6v14','search'=>'M17 17l5 5 M18 10a8 8 0 1 1-16 0 8 8 0 0 1 16 0z'];
    return '<svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><path d="'.$icons[$key].'"/></svg>';
}
function navLink(string $key): void { global $pages,$page; echo '<a class="nav '.($page===$key?'active':'').'" '.($page===$key?'aria-current="page"':'').' href="?page='.$key.'">'.symbol($key).h($pages[$key]).'</a>'; }
function cover(array $b): string {
    $style=((int)$b['id']-1)%6;
    return '<div aria-hidden="true" class="cover cover'.$style.'"><span>'.h($b['title']).'</span><i></i><small>'.h($b['author']).'</small></div>';
}
function dbError(PDOException $e,string $page): string {
    if (($e->errorInfo[1] ?? null)===1062) return $page==='register'?'This email already has an account.':'This ISBN is already in the catalog.';
    error_log($e->getMessage()); return 'The database is unavailable. Check that MySQL is running and that setup.php has completed.';
}
if ($_SERVER['REQUEST_METHOD']==='POST') {
    try { handleAction($page); } catch (DomainException $e) { $error=$e->getMessage(); } catch (PDOException $e) { $error=dbError($e,$page); }
}
?><!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title><?=h($pages[$page] ?? 'Page unavailable')?> · Folio Library</title><link rel="stylesheet" href="assets/style.css"><script src="assets/app.js" defer></script></head><body>
<aside id="sidebar"><a class="brand" href="?page=home"><?=symbol('book')?><span>Folio<small>LIBRARY DESK</small></span></a>
<button type="button" id="menu" aria-controls="navigation" aria-expanded="false">Menu ☰</button>
<nav id="navigation" aria-label="Main navigation"><p>Workspace</p><?php navLink('home'); navLink('catalog'); ?><p>Library tools</p><?php foreach (['add','issue','return','fines'] as $k) navLink($k); ?><div class="bottom"><?php navLink('about'); ?></div></nav></aside>
<div class="shell"><header><span>Library workspace <b>/</b> <strong><?=h($pages[$page] ?? 'Page unavailable')?></strong></span>
<?php if ($user): ?><form method="post" action="?page=logout"><?php csrf(); ?><span class="username"><?=h($user['name'])?></span> <button class="simple">Log out</button></form><?php else: ?><a class="simple" href="?page=login">Log in <span>↗</span></a><?php endif; ?></header>
<main><?php if ($flash): ?><div class="notice" role="status"><?=h($flash)?></div><?php endif; if ($error): ?><div class="notice error" role="alert"><?=h($error)?></div><?php endif;
try {
if ($page==='home'):
$stats=query('SELECT COUNT(*) AS titles,COALESCE(SUM(copies),0) AS copies,(SELECT COUNT(*) FROM loans WHERE returned_on IS NULL) AS issued FROM books')->fetch();
$recent=query('SELECT * FROM books ORDER BY id DESC LIMIT 4')->fetchAll(); ?>
<div class="intro"><div><div class="eyebrow"><i></i> Library workspace</div><h1>Library overview</h1></div><span class="date"><?=h(date('D, d M Y'))?></span></div>
<section class="hero"><div><div class="eyebrow">The collection</div><h2>Between the shelves.</h2><p>Explore the collection and find your next read.</p><a class="cream-btn" href="?page=catalog">Browse catalog <span>→</span></a></div><div class="shelf-art" aria-hidden="true"><div class="arch"><div class="spines"><?php foreach ([1,2,3,4,5,6,7] as $n) echo '<i class="spine s'.$n.'"></i>'; ?></div></div></div></section>
<section class="metrics" aria-label="Library statistics"><?php foreach ([['catalog','Catalog titles',$stats['titles']],['book','Available copies',$stats['copies']-$stats['issued']],['issue','Copies on loan',$stats['issued']]] as [$icon,$label,$count]): ?><div><span class="metric-icon"><?=symbol($icon)?></span><div><small><?=h($label)?></small><strong><?=h($count)?></strong></div></div><?php endforeach; ?></section>
<div class="section-head"><h2>Recently added</h2><a href="?page=catalog">View catalog →</a></div><div class="gallery"><?php foreach ($recent as $b): ?><a class="book-card" href="?page=catalog&amp;q=<?=rawurlencode($b['isbn'])?>"><div class="mat mat<?=((int)$b['id']-1)%6?>"><?=cover($b)?></div><h3><?=h($b['title'])?></h3><p><?=h($b['author'])?></p></a><?php endforeach; ?></div><?php if (!$recent): ?><p>Your collection is empty. Add a book to get started.</p><?php endif;
elseif ($page==='catalog'):
$q=is_string($_GET['q'] ?? null)?trim($_GET['q']):''; $genre=is_string($_GET['genre'] ?? null)?$_GET['genre']:''; $books=catalog($q,$genre); ?>
<div class="intro"><div><div class="eyebrow"><i></i> The collection</div><h1>Book catalog</h1></div><a class="btn" href="?page=add">+ Add book</a></div>
<form class="filters"><input type="hidden" name="page" value="catalog"><label class="search"><?=symbol('search')?><input aria-label="Search titles, authors or ISBN" name="q" placeholder="Search title, author or ISBN" value="<?=h($q)?>"></label><select name="genre" aria-label="Genre"><option value="">All genres</option><?php foreach(query('SELECT DISTINCT genre FROM books ORDER BY genre') as $g): ?><option <?=($genre===$g['genre']?'selected':'')?>><?=h($g['genre'])?></option><?php endforeach; ?></select><button class="btn">Search</button></form>
<div class="section-head"><h2><?=count($books)?> <?=count($books)===1?'title':'titles'?></h2><?php if($genre || $q): ?><a href="?page=catalog">Clear filters</a><?php endif; ?></div>
<div class="tablewrap"><table><thead><tr><th>Book / Author</th><th>Genre</th><th>ISBN</th><th>Available</th><th>Actions</th></tr></thead><tbody><?php foreach($books as $b): ?><tr><td><strong><?=h($b['title'])?></strong><small><?=h($b['author'])?></small></td><td><?=h($b['genre'])?></td><td><?=h($b['isbn'])?></td><td><span class="pill"><?=$b['available']?> / <?=$b['copies']?></span></td><td><div class="links"><?php if($b['available']>0): ?><a href="?page=issue&amp;id=<?=$b['id']?>">Issue</a><?php endif; if($user): ?><a href="?page=edit&amp;id=<?=$b['id']?>">Edit</a><a href="?page=delete&amp;id=<?=$b['id']?>">Delete</a><?php endif; ?></div></td></tr><?php endforeach; ?></tbody></table><?php if(!$books): ?><p class="empty">No matching titles. Try another search or add a book.</p><?php endif; ?></div>
<?php elseif (in_array($page,['login','register'],true)): $reg=$page==='register'; ?>
<div class="eyebrow"><i></i> Library account</div><h1><?=$reg?'Create an account':'Welcome back'?></h1><form method="post" class="panel"><?php csrf(); if($reg) inputField('name','Full name',100,'text','','autocomplete="name"'); inputField('email','Email address',190,'email',$reg?'':($_COOKIE['folio_email'] ?? ''),'autocomplete="email"'); inputField('password','Password',72,'password','',$reg?'minlength="8" autocomplete="new-password"':'autocomplete="current-password"'); if($reg) inputField('confirmation','Confirm password',72,'password','','autocomplete="new-password"'); else { ?><label class="check"><input type="checkbox" name="remember" <?=isset($_COOKIE['folio_email'])?'checked':''?>>Remember my email</label><?php } ?><button class="btn"><?=$reg?'Create account':'Log in'?> →</button><p><?=$reg?'Already registered?':'New to the library desk?'?> <a href="?page=<?=$reg?'login':'register'?>"><?=$reg?'Log in':'Create an account'?></a></p></form>
<?php elseif(in_array($page,['add','edit','delete'],true)):
$id=(int)($_GET['id'] ?? 0); $b=$page==='add'?[]:query('SELECT * FROM books WHERE id=?',[$id])->fetch(); ?>
<div class="eyebrow"><i></i> Catalog management</div><h1><?=h($pages[$page])?></h1><?php if($b===false): ?><p>Book not found. <a href="?page=catalog">Back to catalog</a></p><?php else: ?><form class="panel" method="post"><?php csrf(); ?><input type="hidden" name="book_id" value="<?=$id?>"><?php if($page==='delete'): ?><p>Delete <strong><?=h($b['title'])?></strong> from the catalog? This permanently removes its record.</p><?php else: foreach(['title'=>['Book title',180],'author'=>['Author',120],'genre'=>['Genre',60],'isbn'=>['ISBN',13]] as $key=>[$label,$max]) inputField($key,$label,$max,'text',$b[$key] ?? '',$key==='isbn'?'pattern="([0-9]{9}[0-9X]|[0-9]{13})" title="10 or 13 characters, without hyphens"':''); inputField('copies','Total copies',4,'number',$b['copies'] ?? 1,'min="1" max="9999"'); endif; ?><div class="links"><button class="btn"><?=$page==='delete'?'Delete book':'Save book'?></button><a href="?page=catalog">Cancel</a></div></form><?php endif;
elseif ($page==='issue'): $books=array_filter(catalog(),fn($b)=>$b['available']>0); ?>
<div class="eyebrow"><i></i> Circulation</div><h1>Issue book</h1><?php if($books): ?><form class="panel" method="post"><?php csrf(); ?><label>Book<select required name="book_id"><option value="">Choose an available title</option><?php foreach($books as $b): ?><option value="<?=$b['id']?>" <?=((int)($_POST['book_id'] ?? $_GET['id'] ?? 0)==$b['id']?'selected':'')?>><?=h($b['title'].' · '.$b['author'].' ('.$b['available'].' available)')?></option><?php endforeach; ?></select></label><?php inputField('borrower','Borrower name',100); inputField('member_ref','Member or student ID',80); ?><p class="note">Due <?=niceDate(date('Y-m-d',strtotime('+'.LOAN_DAYS.' days')))?> · <?=LOAN_DAYS?>-day loan · ₹<?=DAILY_FINE?> per overdue day</p><button class="btn">Issue book →</button></form><?php else: ?><p>No copies are available to issue.</p><?php endif;
elseif ($page==='return' || $page==='fines'):
$report=$page==='fines';
$rows=query('SELECT l.*,b.title FROM loans l JOIN books b ON b.id=l.book_id '.($report?'':'WHERE returned_on IS NULL').' ORDER BY due_on,l.id')->fetchAll();
if($report) $rows=array_filter($rows,fn($l)=>fine($l)>0); ?>
<div class="eyebrow"><i></i> Circulation</div><h1><?=h($pages[$page])?></h1><p class="subtitle"><?=$report?'Overdue charges accrue at ₹'.DAILY_FINE.' per day and stop on the return date.':'Record a return to make a copy available again.'?></p>
<div class="section-head"><h2><?=$report?'Fines by loan':'Outstanding loans'?></h2><strong><?=$report?'Total ₹'.array_sum(array_map('fine',$rows)):count($rows).' open'?></strong></div><div class="tablewrap"><table><thead><tr><th>Book / Borrower</th><th>Member ID</th><th>Issued</th><th>Due</th><th>Fine</th><th><?=$report?'Returned':'Action'?></th></tr></thead><tbody><?php foreach($rows as $l): ?><tr><td><strong><?=h($l['title'])?></strong><small><?=h($l['borrower'])?></small></td><td><?=h($l['member_ref'])?></td><td><?=niceDate($l['issued_on'])?></td><td><?=niceDate($l['due_on'])?></td><td>₹<?=fine($l)?></td><td><?php if($report) echo $l['returned_on']?niceDate($l['returned_on']):'On loan'; else { ?><form method="post"><?php csrf(); ?><input type="hidden" name="loan_id" value="<?=$l['id']?>"><button class="simple">Return book</button></form><?php } ?></td></tr><?php endforeach; ?></tbody></table><?php if(!$rows): ?><p class="empty"><?=$report?'No overdue fines to report.':'All books are checked in.'?></p><?php endif; ?></div>
<?php elseif ($page==='about'): ?><div class="eyebrow"><i></i> About us</div><h1>About Folio</h1><article class="panel"><h2>The library desk</h2><p>Folio keeps a shared catalog for a small library. Readers can browse titles and check availability. Library staff use their accounts to maintain the collection and record loans against a borrower’s member or student ID.</p><h2>Borrowing policy</h2><p>Each loan runs for <?=LOAN_DAYS?> days. Overdue copies accrue a fine of ₹<?=DAILY_FINE?> per calendar day until they are returned. Staff can review both current and final charges in the fine report.</p><a href="?page=catalog">Explore the catalog →</a></article>
<?php else: ?><h1>Page unavailable</h1><a href="?page=home">Return to overview</a><?php endif;
} catch(PDOException $e) { echo '<p class="notice error" role="alert">'.h(dbError($e,$page)).'</p>'; }
?></main><footer>Folio Library Desk <span>Collection &amp; circulation</span></footer></div></body></html>
