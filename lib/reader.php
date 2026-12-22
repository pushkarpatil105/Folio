<?php
declare(strict_types=1);

function reserveButton(array $book): void {
    static $reserved, $borrowed;
    $id = $_SESSION['user']['id'];
    $reserved ??= query('SELECT book_id FROM reservations WHERE reader_id=?',[$id])->fetchAll(PDO::FETCH_COLUMN);
    $borrowed ??= query('SELECT book_id FROM loans WHERE reader_id=? AND returned_on IS NULL',[$id])->fetchAll(PDO::FETCH_COLUMN);
    if (in_array($book['id'],$reserved) || in_array($book['id'],$borrowed)) {
        echo '<a href="?page=dashboard<?=h(tabQuery())?>">View in my library</a>';
        return;
    }
    ?>
    <form method="post" action="?page=reserve<?=h(tabQuery())?>">
        <?php csrf(); ?>
        <input type="hidden" name="book_id" value="<?=$book['id']?>">
        <button class="simple"><?=$book['available'] > $book['waiting'] ? 'Reserve' : 'Join waitlist'?></button>
    </form>
    <?php
}

function renderBook(int $id): void {
    global $reader;
    $book = query('SELECT b.*,(SELECT COUNT(*) FROM reservations WHERE book_id=b.id) AS waiting,copies-(SELECT COUNT(*) FROM loans WHERE book_id=b.id AND returned_on IS NULL) AS available FROM books b WHERE id=?',[$id])->fetch();
    if (!$book) {
        echo '<p>Book unavailable. <a href="?page=catalog<?=h(tabQuery())?>">Browse catalog</a></p>';
        return;
    }
    $isbn = $book['isbn'];
    // Alternate editions for the starter collection, keyed by the catalog ISBN.
    $gutenberg = [
        '9780141439976'=>35, '9780147514011'=>514, '9780141321066'=>17396,
        '9780140390445'=>205, '9780141439518'=>1342, '9780141439761'=>11,
        '9780141034355'=>1661,
    ];
    $alternate = isset($gutenberg[$isbn]) ? 'https://www.gutenberg.org/ebooks/'.$gutenberg[$isbn].'.html.images' : null;
    if ($isbn === '9780156787338') $alternate = 'https://gutenberg.net.au/ebooks02/0200791h.html';
    ?>
    <a href="?page=catalog<?=h(tabQuery())?>">← Catalog</a>
    <section class="book-detail">
        <div class="mat"><?=cover($book)?></div>
        <div>
            <div class="eyebrow"><?=h($book['genre'])?></div>
            <h1><?=h($book['title'])?></h1><?=editionLabel($book)?>
            <p><?=h($book['author'])?> · ISBN <?=h($isbn)?></p>
            <div class="links"><span class="pill"><?=$book['available']?> of <?=$book['copies']?> copies in stock · <?=$book['waiting']?> reserved</span>
            <?php if ($reader) reserveButton($book); ?></div>
        </div>
    </section>
    <section class="reading" data-isbn="<?=h($isbn)?>">
        <h2>Read with Google Books</h2>
        <p role="status" id="preview-status">Checking reading access for this edition…</p>
        <div class="links">
            <?php if ($alternate): ?>
                <a class="btn" target="_blank" rel="noopener noreferrer" href="<?=h($alternate)?>">Read free edition ↗</a>
            <?php endif; ?>
            <a class="btn" id="google-link" target="_blank" rel="noopener noreferrer" href="https://books.google.com/books?vid=ISBN<?=rawurlencode($isbn)?>">Open Google Books ↗</a>
            <a target="_blank" rel="noopener noreferrer" href="https://books.google.com/books?q=<?=rawurlencode($book['title'].' '.$book['author'])?>">Find other editions ↗</a>
        </div>
        <div id="viewer" hidden></div>
    </section>
    <?php
}

function renderReservations(?int $readerId=null, int $bookId=0): void {
    $queue=queueRows($readerId,$bookId);
    ?>
    <section data-sync="reservations">
    <div class="section-head"><h2><?=$readerId?'My reservations':'Reservations'?></h2><span><?=count($queue)?> active</span></div>
    <?php if ($bookId): ?><a href="?page=queue<?=h(tabQuery())?>">View all reservations</a><?php endif; ?>
    <?php if (!$queue): ?><p>No active reservations.</p><?php endif;
    foreach ($queue as $hold):
        $ready = $hold['position_no'] <= $hold['available']; ?>
        <article class="desk-row">
            <div><strong><?=h($hold['title'])?></strong><?=editionLabel($hold)?>
            <small>ISBN <?=h($hold['isbn'])?></small>
            <?php if (!$readerId): ?><small><?=h($hold['name'].' · '.$hold['email'])?></small><?php endif; ?></div>
            <span class="pill"><?=$ready ? 'Ready for pickup' : 'Queue position '.$hold['position_no']?></span>
            <?php if ($readerId): ?>
                <form method="post" action="?page=cancel<?=h(tabQuery())?>"><?php csrf(); ?>
                    <input type="hidden" name="book_id" value="<?=$hold['book_id']?>">
                    <button class="simple">Cancel reservation</button>
                </form>
            <?php elseif ($ready): ?>
                <a class="btn" href="?page=issue&amp;id=<?=$hold['book_id']?>&amp;reader=<?=$hold['reader_id']?><?=h(tabQuery())?>">Issue to reader</a>
            <?php endif; ?>
        </article>
    <?php endforeach; ?>
    </section>
    <?php
}

function renderDashboard(int $reader): void {
    dailyNotices($reader);
    $loans=query('SELECT l.*, b.title, b.edition, EXISTS(SELECT 1 FROM reservations r WHERE r.book_id=b.id) AS waiting
        FROM loans l JOIN books b ON l.book_id=b.id WHERE l.reader_id=? AND l.returned_on IS NULL ORDER BY due_on',[$reader])->fetchAll();
    $notices=query('SELECT n.*,b.title,b.edition FROM fine_notices n JOIN loans l ON n.loan_id=l.id JOIN books b ON b.id=l.book_id WHERE l.reader_id=? ORDER BY notice_date DESC,n.loan_id DESC',[$reader])->fetchAll();
    ?>
    <div class="intro" data-library-date="<?=date('Y-m-d')?>"><div><div class="eyebrow">Reader · R-<?=$reader?></div><h1>My library</h1></div>
        <a href="#inbox" data-sync="notice-count" class="simple">Notices (<?=count($notices)?>)</a></div>
    <section class="discover">
        <h2>Find your next read</h2>
        <form class="links"><?php tabInput(); ?><input type="hidden" name="page" value="catalog">
            <input aria-label="Search catalog" placeholder="Title, edition, author or ISBN" name="q">
            <button class="cream-btn">Search →</button>
        </form>
    </section>
    <section data-sync="loans">
    <div class="section-head"><h2>My issued books</h2><strong>Current fines ₹<?=array_sum(array_map('fine',$loans))?></strong></div>
    <?php if (!$loans): ?><p>No books checked out. Choose a title below to reserve it.</p><?php endif;
    foreach ($loans as $loan):
        $amount=fine($loan); ?>
        <article class="desk-row">
            <div><a href="?page=read&amp;id=<?=$loan['book_id']?><?=h(tabQuery())?>"><strong><?=h($loan['title'])?></strong></a><?=editionLabel($loan)?>
            <small>Issued <?=niceDate($loan['issued_on'])?> · Due <?=niceDate($loan['due_on'])?></small></div>
            <?php if ($amount): ?><span class="late"><?=$amount/DAILY_FINE?> days overdue · ₹<?=$amount?></span>
            <?php elseif ($loan['renewed']): ?><span class="pill">Extended once</span>
            <?php elseif ($loan['waiting']): ?><span>Renewal paused · reader waiting</span>
            <?php else: ?>
                <form method="post" action="?page=renew<?=h(tabQuery())?>"><?php csrf(); ?>
                    <input type="hidden" name="book_id" value="<?=$loan['book_id']?>">
                    <input type="hidden" name="loan_id" value="<?=$loan['id']?>">
                    <button class="simple">Extend by <?=RENEW_DAYS?> days</button>
                </form>
            <?php endif; ?>
        </article>
    <?php endforeach; ?>
    </section>
    <?php renderReservations($reader); ?>
    <section data-sync="discovery">
    <div class="section-head"><h2>Discover books</h2><a href="?page=catalog<?=h(tabQuery())?>">All titles →</a></div>
    <div class="gallery">
        <?php foreach (array_slice(catalog(),0,4) as $book): ?>
        <article class="book-card">
            <a href="?page=read&amp;id=<?=$book['id']?><?=h(tabQuery())?>">
                <div class="mat mat<?=($book['id']-1)%6?>"><?=cover($book)?></div>
                <h3><?=h($book['title'])?></h3><?=editionLabel($book)?>
            </a>
            <p><?=h($book['author'])?></p>
            <?php reserveButton($book); ?>
        </article>
        <?php endforeach; ?>
    </div>
    </section>
    <section id="inbox" data-sync="inbox"><div class="section-head"><h2>Notices from the library</h2></div>
    <?php if (!$notices): ?><p>No fine notices.</p><?php endif;
    foreach ($notices as $notice): ?>
        <div class="desk-row"><div><strong><?=h($notice['title'])?></strong><?=editionLabel($notice)?>
            <small><?=niceDate($notice['notice_date'])?> · Day <?=$notice['amount']/DAILY_FINE?> overdue</small></div>
            <span>+₹<?=DAILY_FINE?> that day · ₹<?=$notice['amount']?> to date</span></div>
    <?php endforeach; ?></section>
    <?php
}
