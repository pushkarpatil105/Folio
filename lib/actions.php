<?php
function fields(array $limits): array {
    $out=[];
    foreach ($limits as $key=>$limit) {
        $v=value($key);
        if ($v==='' || mb_strlen($v)>$limit) throw new DomainException('Please check the '.str_replace('_',' ',$key).' field.');
        $out[]=$v;
    }
    return $out;
}
function handleAction(string $page): void {
    if (!hash_equals($_SESSION['csrf'],value('csrf'))) throw new DomainException('This form expired. Please submit it again.');
    if ($page==='login' || $page==='register') {
        $email=value('email'); $password=$_POST['password'] ?? '';
        if (!filter_var($email,FILTER_VALIDATE_EMAIL) || strlen($email)>190 || !is_string($password)) throw new DomainException('Enter a valid email address and password.');
        if ($page==='register') {
            [$name]=fields(['name'=>100]);
            if (strlen($password)<8 || strlen($password)>72 || $password!==($_POST['confirmation'] ?? null)) throw new DomainException('Use an 8–72 byte password and enter it twice.');
            query('INSERT INTO users(name,email,password_hash) VALUES(?,?,?)',[$name,$email,password_hash($password,PASSWORD_DEFAULT)]);
            $_SESSION['flash']='Your account is ready. Please sign in.';
            go('?page=login');
        }
        $user=query('SELECT * FROM users WHERE email=?',[$email])->fetch();
        if (!$user || !password_verify($password,$user['password_hash'])) throw new DomainException('The email or password is incorrect.');
        session_regenerate_id(true);
        $_SESSION['user']=['id'=>$user['id'],'name'=>$user['name']];
        $remember=isset($_POST['remember']);
        setcookie('folio_email',$remember?$email:'',['expires'=>time()+($remember?2592000:-3600),'httponly'=>true,'secure'=>!empty($_SERVER['HTTPS']),'samesite'=>'Lax']);
        $next=$_SESSION['next'] ?? 'home';
        unset($_SESSION['next']);
        go('?page='.$next);
    }
    if (empty($_SESSION['user'])) go('?page=login');
    if ($page==='logout') { $_SESSION=[]; session_destroy(); go('?page=home'); }
    if (in_array($page,['add','edit','delete','issue','return'],true)) {
        $pdo=db(); $pdo->beginTransaction();
        try {
            if ($page==='add' || $page==='edit') {
                $data=fields(['title'=>180,'author'=>120,'genre'=>60,'isbn'=>13]);
                if (!preg_match('/^(?:\d{9}[\dX]|\d{13})$/D',$data[3])) throw new DomainException('Enter a 10- or 13-character ISBN without spaces or hyphens.');
                $copies=filter_var(value('copies'),FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>9999]]);
                if (!$copies) throw new DomainException('Enter between 1 and 9,999 copies.');
                $data[]=$copies;
            }
            if (in_array($page,['edit','delete','issue'],true)) {
                $id=(int)value('book_id');
                $book=query('SELECT * FROM books WHERE id=? FOR UPDATE',[$id])->fetch();
                if (!$book) throw new DomainException('Choose an existing book.');
                $active=(int)query('SELECT COUNT(*) FROM loans WHERE book_id=? AND returned_on IS NULL',[$id])->fetchColumn();
            }
            switch ($page) {
                case 'add':
                    query('INSERT INTO books(title,author,genre,isbn,copies) VALUES(?,?,?,?,?)',$data);
                    $message='Book added to the catalog.'; break;
                case 'edit':
                    if ($copies<$active) throw new DomainException('Copies must cover all outstanding loans.');
                    $data[]=$id;
                    query('UPDATE books SET title=?,author=?,genre=?,isbn=?,copies=? WHERE id=?',$data);
                    $message='Book details updated.'; break;
                case 'delete':
                    if (query('SELECT id FROM loans WHERE book_id=? LIMIT 1',[$id])->fetch()) throw new DomainException('This book has loan records and must stay in the catalog.');
                    query('DELETE FROM books WHERE id=?',[$id]);
                    $message='Book deleted.'; break;
                case 'issue':
                    [$borrower,$member]=fields(['borrower'=>100,'member_ref'=>80]);
                    if ($active>=(int)$book['copies']) throw new DomainException('All copies of this title are on loan.');
                    query('INSERT INTO loans(book_id,issued_by,borrower,member_ref,issued_on,due_on) VALUES(?,?,?,?,?,?)',[$id,$_SESSION['user']['id'],$borrower,$member,date('Y-m-d'),date('Y-m-d',strtotime('+'.LOAN_DAYS.' days'))]);
                    $message='Book issued to '.$borrower.'.'; break;
                case 'return':
                    $loan=query('SELECT * FROM loans WHERE id=? FOR UPDATE',[(int)value('loan_id')])->fetch();
                    if (!$loan || $loan['returned_on']) throw new DomainException('Choose an outstanding loan.');
                    query('UPDATE loans SET returned_on=? WHERE id=?',[date('Y-m-d'),$loan['id']]);
                    $message='Return recorded. Fine: ₹'.fine($loan).'.'; break;
            }
            $pdo->commit();
        } catch (Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); throw $e; }
        $_SESSION['flash']=$message;
        go('?page='.(in_array($page,['return','issue'],true)?'return':'catalog'));
    }
}
