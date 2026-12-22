<?php
declare(strict_types=1);
require __DIR__.'/lib/bootstrap.php';
require __DIR__.'/lib/actions.php';
require __DIR__.'/lib/circulation.php';
require __DIR__.'/lib/reader.php';
require __DIR__.'/lib/session.php';
$pages=['home'=>'Overview','catalog'=>'Book catalog','add'=>'Add book','edit'=>'Edit book','delete'=>'Delete book','issue'=>'Issue book','return'=>'Return book','fines'=>'Fine report','about'=>'About Folio','login'=>'Log in','register'=>'Create account','logout'=>'Log out'];
$pages += ['dashboard'=>'My library','queue'=>'Reservations','read'=>'Read online','reserve'=>'Reserve','cancel'=>'Cancel','renew'=>'Renew'];
$page=is_string($_GET['page'] ?? null)?$_GET['page']:'home';
if (!isset($pages[$page])) { http_response_code(404); $page='missing'; }
$user=$_SESSION['user'] ?? null;
if ($user && !isset($user['role'])) {
    unset($_SESSION['user']);
    $user=null;
}
$staff=($user['role'] ?? '')==='librarian';
$reader=($user['role'] ?? '')==='reader';
if ($staff) $pages['home']='Librarian dashboard';
if ($reader && $page==='home') go('?page=dashboard');
if (in_array($page,READER_PAGES,true) && !$reader) go($staff?'?page=home':'?page=login');
if ($reader && in_array($page,STAFF_PAGES,true)) go('?page=dashboard');
if ($user && in_array($page,['login','register'],true)) go($staff?'?page=home':'?page=dashboard');
if (!$user && in_array($page,[...STAFF_PAGES,'logout'],true)) {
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
function navLink(string $key): void { global $pages,$page; echo '<a class="nav '.($page===$key?'active':'').'" '.($page===$key?'aria-current="page"':'').' href="?page='.$key.h(tabQuery()).'">'.symbol(['dashboard'=>'book','queue'=>'catalog'][$key] ?? $key).h($pages[$key]).'</a>'; }
function cover(array $b): string {
    $style=((int)$b['id']-1)%6;
    $length = mb_strlen($b['title']);
    $size = $length > 28 ? ' compact' : ($length > 17 ? ' medium' : '');
    return '<div aria-hidden="true" class="cover cover'.$style.$size.'"><span>'.h($b['title']).'</span><i></i><small>'.h($b['author']).'</small></div>';
}
function dbError(PDOException $e,string $page): string {
    if (($e->errorInfo[1] ?? null)===1062) return $page==='register'?'This email already has an account.':'This ISBN is already in the catalog.';
    error_log($e->getMessage());
    $code = (int)($e->errorInfo[1] ?? $e->getCode());
    switch ($code) {
        case 1044:
        case 1045:
            return 'MySQL denied access. Check the database username, password and database permissions.';
        case 1049:
            return 'MySQL could not find the configured database. Check its full name, including the hosting account prefix.';
        case 1146:
            return 'A required library table is missing. Import the library SQL into the selected database using phpMyAdmin.';
        case 2002:
        case 2003:
        case 2005:
            return 'Could not reach MySQL. Check the hostname and port in the database settings.';
        default:
            return 'Database request failed (code '.$code.'). Check the hosting error log for details.';
    }
}
if ($_SERVER['REQUEST_METHOD']==='POST') {
    try { handleAction($page); } catch (DomainException $e) { $error=$e->getMessage(); } catch (PDOException $e) { $error=dbError($e,$page); }
}
if (in_array($page,['reserve','cancel','renew'],true)) $page='dashboard';
?><!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title><?=h($pages[$page] ?? 'Page unavailable')?> · Folio Library</title><link rel="stylesheet" href="assets/style.css"><script src="assets/app.js" defer></script></head><body>
<aside id="sidebar"><a class="brand" href="?page=home<?=h(tabQuery())?>"><?=symbol('book')?><span>Folio<small>LIBRARY DESK</small></span></a>
<button type="button" id="menu" aria-controls="navigation" aria-expanded="false">Menu ☰</button>
<nav id="navigation" aria-label="Main navigation"><p>Workspace</p><?php navLink($reader?'dashboard':'home');
navLink('catalog');
if ($staff): ?><p>Library tools</p><?php foreach (['add','queue','issue','return','fines'] as $k) navLink($k); endif; ?><div class="bottom"><?php navLink('about'); ?></div></nav></aside>
<div class="shell"><header><span>Library workspace <b>/</b> <strong><?=h($pages[$page] ?? 'Page unavailable')?></strong></span>
<?php if ($user): ?><form method="post" action="?page=logout<?=h(tabQuery())?>"><?php csrf(); ?><span class="username"><?=h($user['name'])?> · <?=ucfirst($user['role'])?></span> <a class="another-login" href="?page=login" target="_blank" rel="noopener">Sign in another tab ↗</a><button class="simple">Log out</button></form><?php else: ?><a class="simple" href="?page=login<?=h(tabQuery())?>">Log in <span>↗</span></a><?php endif; ?></header>
<main><?php if ($flash): ?><div class="notice" role="status"><?=h($flash)?></div><?php endif; if ($error): ?><div class="notice error" role="alert"><?=h($error)?></div><?php endif;
try {
if ($page==='dashboard'):
    renderDashboard((int)$user['id']);
elseif ($page==='queue'):
    renderReservations(null,(int)($_GET['book'] ?? 0));
elseif ($page==='read'):
    renderBook((int)($_GET['id'] ?? 0));
elseif ($page==='home'):
$stats=query('SELECT COUNT(*) AS titles,COALESCE(SUM(copies),0) AS copies,(SELECT COUNT(*) FROM loans WHERE returned_on IS NULL) AS issued FROM books')->fetch();
$recent=query('SELECT * FROM books ORDER BY id DESC LIMIT 4')->fetchAll(); ?>
<div class="intro"><div><div class="eyebrow"><i></i> Library workspace</div><h1>Library overview</h1></div><span class="date"><?=h(date('D, d M Y'))?></span></div>
<section class="hero"><div><div class="eyebrow">The collection</div><h2>Between the shelves.</h2><p>Explore the collection and find your next read.</p><a class="cream-btn" href="?page=catalog<?=h(tabQuery())?>">Browse catalog <span>→</span></a></div><div class="shelf-art" aria-hidden="true"><div class="arch"><div class="spines"><?php foreach ([1,2,3,4,5,6,7] as $n) echo '<i class="spine s'.$n.'"></i>'; ?></div></div></div></section>
<section class="metrics" data-sync="statistics" aria-label="Library statistics"><?php foreach ([['catalog','Catalog titles',$stats['titles']],['book','Available copies',$stats['copies']-$stats['issued']],['issue','Copies on loan',$stats['issued']]] as [$icon,$label,$count]): ?><div><span class="metric-icon"><?=symbol($icon)?></span><div><small><?=h($label)?></small><strong><?=h($count)?></strong></div></div><?php endforeach; ?></section>
<section data-sync="recent">
<div class="section-head"><h2>Recently added</h2><a href="?page=catalog<?=h(tabQuery())?>">View catalog →</a></div><div class="gallery"><?php foreach ($recent as $b): ?><a class="book-card" href="?page=read&amp;id=<?=$b['id']?><?=h(tabQuery())?>"><div class="mat mat<?=((int)$b['id']-1)%6?>"><?=cover($b)?></div><h3><?=h($b['title'])?></h3><?=editionLabel($b)?><p><?=h($b['author'])?></p></a><?php endforeach; ?></div><?php if (!$recent): ?><p>Your collection is empty. Add a book to get started.</p><?php endif;
?></section><?php elseif ($page==='catalog'):
$q=is_string($_GET['q'] ?? null)?trim($_GET['q']):''; $genre=is_string($_GET['genre'] ?? null)?$_GET['genre']:''; $books=catalog($q,$genre); ?>
<div class="intro"><div><div class="eyebrow"><i></i> The collection</div><h1>Book catalog</h1></div><?php if ($staff): ?><a class="btn" href="?page=add<?=h(tabQuery())?>">+ Add book</a><?php elseif (!$reader): ?><a class="btn" href="?page=login<?=h(tabQuery())?>">Log in to reserve</a><?php endif; ?></div>
<form class="filters"><?php tabInput(); ?><input type="hidden" name="page" value="catalog"><label class="search"><?=symbol('search')?><input aria-label="Search by title, edition, author or ISBN" name="q" placeholder="Title, edition, author or ISBN" value="<?=h($q)?>"></label><select name="genre" aria-label="Genre"><option value="">All genres</option><?php foreach(query('SELECT DISTINCT genre FROM books ORDER BY genre') as $g): ?><option <?=($genre===$g['genre']?'selected':'')?>><?=h($g['genre'])?></option><?php endforeach; ?></select><button class="btn">Search</button></form>
<section data-sync="catalog">
<div class="section-head"><h2><?=count($books)?> <?=count($books)===1?'title':'titles'?></h2><?php if($genre || $q): ?><a href="?page=catalog<?=h(tabQuery())?>">Clear filters</a><?php endif; ?></div>
<div class="tablewrap"><table><thead><tr><th>Book / Author</th><th>Genre</th><th>ISBN</th><th>In stock</th><th>Actions</th></tr></thead><tbody><?php foreach($books as $b): ?><tr><td><strong><?=h($b['title'])?></strong><?=editionLabel($b)?><small><?=h($b['author'])?></small></td><td><?=h($b['genre'])?></td><td><?=h($b['isbn'])?></td><td><span class="pill"><?=$b['available']?> / <?=$b['copies']?></span>
<?php if ($staff && $b['waiting']): ?><small><a href="?page=queue&amp;book=<?=$b['id']?><?=h(tabQuery())?>"><?=$b['waiting']?> reserved</a></small>
<?php elseif ($b['waiting']): ?><small><?=$b['waiting']?> reserved</small><?php endif; ?></td><td><div class="links"><a href="?page=read&amp;id=<?=$b['id']?><?=h(tabQuery())?>">Read online</a>
<?php if ($reader) reserveButton($b);
if($staff && $b['available']>0): ?><a href="?page=issue&amp;id=<?=$b['id']?><?=h(tabQuery())?>">Issue</a><?php endif; if($staff): ?><a href="?page=edit&amp;id=<?=$b['id']?><?=h(tabQuery())?>">Edit</a><a href="?page=delete&amp;id=<?=$b['id']?><?=h(tabQuery())?>">Delete</a><?php endif; ?></div></td></tr><?php endforeach; ?></tbody></table><?php if(!$books): ?><p class="empty">No matching titles. Try another search or add a book.</p><?php endif; ?></div>
</section>
<?php elseif (in_array($page,['login','register'],true)): $reg=$page==='register'; ?>
<div class="eyebrow"><i></i> Library account</div><h1><?=$reg?'Create an account':'Welcome back'?></h1><form method="post" class="panel">
<?php if ($reg): ?>
<fieldset class="account-types">
    <legend>Account type</legend>
    <?php foreach (['reader'=>'Discover and reserve books','librarian'=>'Manage books and checkouts'] as $role=>$details): ?>
    <label>
        <input type="radio" name="role" value="<?=$role?>" required <?=($role===(value('role') ?: 'reader'))?'checked':''?>>
        <span><?=ucfirst($role)?><small><?=$details?></small></span>
    </label>
    <?php endforeach; ?>
</fieldset>
<?php if (!localRegistration()): ?>
<label id="staff-invite">Librarian invitation code<input name="staff_code" type="password" autocomplete="off"></label>
<?php endif; ?>
<?php else: ?><p>Sign in with your reader or librarian email.</p><?php endif; ?>
<?php csrf(); if($reg) inputField('name','Full name',100,'text','','autocomplete="name"'); inputField('email','Email address',190,'email',$reg?'':($_COOKIE['folio_email'] ?? ''),'autocomplete="email"'); inputField('password','Password',72,'password','',$reg?'minlength="8" autocomplete="new-password"':'autocomplete="current-password"'); if($reg) inputField('confirmation','Confirm password',72,'password','','autocomplete="new-password"'); else { ?><label class="check"><input type="checkbox" name="remember" <?=isset($_COOKIE['folio_email'])?'checked':''?>>Remember my email</label><?php } ?><button class="btn"><?=$reg?'Create account':'Log in'?> →</button><p><?=$reg?'Already registered?':'New to the library desk?'?> <a href="?page=<?=$reg?'login':'register'?>"><?=$reg?'Log in':'Create an account'?></a></p></form>
<?php elseif(in_array($page,['add','edit','delete'],true)):
$id=(int)($_GET['id'] ?? 0); $b=$page==='add'?[]:query('SELECT * FROM books WHERE id=?',[$id])->fetch(); ?>
<div class="eyebrow"><i></i> Catalog management</div><h1><?=h($pages[$page])?></h1><?php if($b===false): ?><p>Book not found. <a href="?page=catalog<?=h(tabQuery())?>">Back to catalog</a></p><?php else: ?><form class="panel" method="post"><?php csrf(); ?><input type="hidden" name="book_id" value="<?=$id?>"><?php if($page==='delete'): ?><p>Delete <strong><?=h($b['title'])?></strong><?=editionLabel($b)?> from the catalog? This permanently removes its record.</p><?php else:
inputField('isbn','ISBN',20,'text',$b['isbn'] ?? '','id="isbn"');
?><button class="simple" type="button" id="lookup">Find on Google Books</button>
<p id="lookup-status" role="status">Enter an ISBN to look up this edition. Open Library can supply details if Google Books is unavailable.</p>
<?php inputField('title','Book title',180,'text',$b['title'] ?? ''); ?>
<label>Edition (optional)
    <input name="edition" maxlength="100" placeholder="e.g. 2nd edition or Penguin Classics · 2005"
           value="<?=h(isset($_POST['edition']) ? value('edition') : ($b['edition'] ?? ''))?>">
</label>
<?php foreach(['author'=>['Author',120],'genre'=>['Genre',60]] as $key=>[$label,$max]) inputField($key,$label,$max,'text',$b[$key] ?? ''); inputField('copies','Total copies',4,'number',$b['copies'] ?? 1,'min="1" max="9999"'); endif; ?><div class="links"><button class="btn"><?=$page==='delete'?'Delete book':'Save book'?></button><a href="?page=catalog<?=h(tabQuery())?>">Cancel</a></div></form><?php endif;
elseif ($page==='issue'): $books=array_filter(catalog(),fn($b)=>$b['available']>0); ?>
<div class="eyebrow"><i></i> Circulation</div><h1>Issue book</h1><?php if($books): ?><form class="panel" method="post"><?php csrf(); ?><label>Book<select required name="book_id"><option value="">Choose an available title</option><?php foreach($books as $b): ?><option value="<?=$b['id']?>" <?=((int)($_POST['book_id'] ?? $_GET['id'] ?? 0)==$b['id']?'selected':'')?>><?=h($b['title'].($b['edition']!==''?' · '.$b['edition']:'').' · '.$b['author'].' ('.$b['available'].' available)')?></option><?php endforeach; ?></select></label><label>Reader account<select name="reader_id" id="reader-select">
<option value="">Walk-in borrower</option>
<?php foreach(query('SELECT id,name,email FROM readers ORDER BY name') as $account): ?>
<option value="<?=$account['id']?>" <?=($account['id']==($_POST['reader_id'] ?? $_GET['reader'] ?? 0)?'selected':'')?>><?=h($account['name'].' · '.$account['email'])?></option>
<?php endforeach; ?></select></label>
<p>Choose an account for dashboard access, renewal and daily fine notices.</p>
<div id="walk-in"><?php inputField('borrower','Walk-in borrower name',100); inputField('member_ref','Member or student ID',80); ?></div><?php  ?><p class="note">Due <?=niceDate(date('Y-m-d',strtotime('+'.LOAN_DAYS.' days')))?> · <?=LOAN_DAYS?>-day loan · ₹<?=DAILY_FINE?> per overdue day</p><button class="btn">Issue book →</button></form><?php else: ?><p>No copies are available to issue.</p><?php endif;
elseif ($page==='return' || $page==='fines'):
$report=$page==='fines';
$rows=query('SELECT l.*,b.title,b.edition FROM loans l JOIN books b ON b.id=l.book_id '.($report?'':'WHERE returned_on IS NULL').' ORDER BY due_on,l.id')->fetchAll();
if ($report) { ?><form method="post" class="links"><?php csrf(); ?><button class="btn">Send daily fine notices</button><span>One notice per day for each linked overdue loan.</span></form><?php }
if($report) $rows=array_filter($rows,fn($l)=>fine($l)>0); ?>
<div class="eyebrow"><i></i> Circulation</div><h1><?=h($pages[$page])?></h1><p class="subtitle"><?=$report?'Overdue charges accrue at ₹'.DAILY_FINE.' per day and stop on the return date.':'Record a return to make a copy available again.'?></p>
<div class="section-head"><h2><?=$report?'Fines by loan':'Outstanding loans'?></h2><strong><?=$report?'Total ₹'.array_sum(array_map('fine',$rows)):count($rows).' open'?></strong></div><div class="tablewrap"><table><thead><tr><th>Book / Borrower</th><th>Member ID</th><th>Issued</th><th>Due</th><th>Fine</th><th><?=$report?'Returned':'Action'?></th></tr></thead><tbody><?php foreach($rows as $l): ?><tr><td><strong><?=h($l['title'])?></strong><?=editionLabel($l)?><small><?=h($l['borrower'])?></small></td><td><?=h($l['member_ref'])?></td><td><?=niceDate($l['issued_on'])?></td><td><?=niceDate($l['due_on'])?></td><td>₹<?=fine($l)?></td><td><?php if($report) echo $l['returned_on']?niceDate($l['returned_on']):'On loan'; else { ?><form method="post"><?php csrf(); ?><input type="hidden" name="loan_id" value="<?=$l['id']?>"><button class="simple">Return book</button></form><?php } ?></td></tr><?php endforeach; ?></tbody></table><?php if(!$rows): ?><p class="empty"><?=$report?'No overdue fines to report.':'All books are checked in.'?></p><?php endif; ?></div>
<?php elseif ($page==='about'): ?><div class="eyebrow"><i></i> About us</div><h1>About Folio</h1><article class="panel"><h2>The library desk</h2><p>Folio keeps a shared catalog for a small library. Readers can browse titles and check availability. Library staff use their accounts to maintain the collection and record loans against a borrower’s member or student ID.</p><h2>Borrowing policy</h2><p>Each loan runs for <?=LOAN_DAYS?> days. Readers can extend an on-time loan once by <?=RENEW_DAYS?> days when nobody is waiting. The library holds available copies in reservation order until pickup or cancellation. Overdue copies accrue a fine of ₹<?=DAILY_FINE?> per calendar day until they are returned. Staff can review both current and final charges in the fine report.</p><a href="?page=catalog<?=h(tabQuery())?>">Explore the catalog →</a></article>
<?php else: ?><h1>Page unavailable</h1><a href="?page=home<?=h(tabQuery())?>">Return to overview</a><?php endif;
} catch(PDOException $e) { echo '<p class="notice error" role="alert">'.h(dbError($e,$page)).'</p>'; }
?></main><footer>Folio Library Desk <span>Collection &amp; circulation</span></footer></div></body></html>
