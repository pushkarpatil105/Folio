-- Select the destination database in phpMyAdmin before importing.
CREATE TABLE IF NOT EXISTS readers (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL,
    email VARCHAR(190) NOT NULL UNIQUE,
    password_hash VARCHAR(255) NOT NULL,
    role ENUM('reader') NOT NULL DEFAULT 'reader'
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS librarians (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL,
    email VARCHAR(190) NOT NULL UNIQUE,
    password_hash VARCHAR(255) NOT NULL,
    role ENUM('librarian') NOT NULL DEFAULT 'librarian'
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS books (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, title VARCHAR(180) NOT NULL, edition VARCHAR(100) NOT NULL DEFAULT '', author VARCHAR(120) NOT NULL, genre VARCHAR(60) NOT NULL, isbn VARCHAR(13) NOT NULL UNIQUE, copies INT UNSIGNED NOT NULL) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS loans (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    book_id INT UNSIGNED NOT NULL,
    issued_by INT UNSIGNED NOT NULL,
    borrower VARCHAR(100) NOT NULL,
    member_ref VARCHAR(80) NOT NULL,
    issued_on DATE NOT NULL,
    due_on DATE NOT NULL,
    returned_on DATE NULL,
    reader_id INT UNSIGNED NULL,
    renewed BOOLEAN NOT NULL DEFAULT FALSE,
    FOREIGN KEY (reader_id) REFERENCES readers(id),
    FOREIGN KEY (book_id) REFERENCES books(id),
    FOREIGN KEY (issued_by) REFERENCES librarians(id),
    INDEX (book_id, returned_on)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS setup_history (version INT PRIMARY KEY) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS reservations (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    book_id INT UNSIGNED NOT NULL,
    reader_id INT UNSIGNED NOT NULL,
    requested_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE (book_id, reader_id),
    INDEX (book_id, id),
    FOREIGN KEY (reader_id) REFERENCES readers(id),
    FOREIGN KEY (book_id) REFERENCES books(id)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS fine_notices (
    loan_id INT UNSIGNED NOT NULL,
    notice_date DATE NOT NULL,
    amount INT UNSIGNED NOT NULL,
    PRIMARY KEY (loan_id, notice_date),
    FOREIGN KEY (loan_id) REFERENCES loans(id)
) ENGINE=InnoDB;
