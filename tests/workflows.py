"""Run from the project root with Python, requests, and the local XAMPP services."""
import os
import re
import socket
import subprocess
import time
import uuid
from urllib.parse import unquote
from pathlib import Path

import requests

ROOT = Path(__file__).resolve().parents[1]
PHP = os.environ.get("PHP_BIN", r"C:\xampp\php\php.exe")
MYSQL = os.environ.get("MYSQL_BIN", r"C:\xampp\mysql\bin\mysql.exe")
name = "folio_test_" + uuid.uuid4().hex
env = dict(os.environ, LIBRARY_DB=name)
if env.get("LIBRARY_PASSWORD"):
    env["MYSQL_PWD"] = env["LIBRARY_PASSWORD"]
client = [MYSQL, "-h", env.get("LIBRARY_HOST", "127.0.0.1"), "-P",
          env.get("LIBRARY_PORT", "3306"), "-u", env.get("LIBRARY_USER", "root")]


def sql(statement):
    subprocess.run(client + ["-e", statement], check=True, env=env)


def run(base):
    session = requests.Session()
    session.trust_env = False

    def get(page):
        response = session.get(base, params={"page": page}, timeout=5)
        response.raise_for_status()
        return response

    def post(page, **data):
        token = re.search(r'name="csrf" value="([a-f0-9]+)"', get(page.split("&")[0]).text)
        assert token, page
        response = session.post(base + "?page=" + page, data=dict(data, csrf=token[1]), timeout=5)
        response.raise_for_status()
        assert "Fatal error" not in response.text
        return response.text

    assert "Between the shelves." in get("home").text
    assert "Borrowing policy" in get("about").text
    assert "page=login" in get("fines").url
    email = "staff@example.test"
    assert "Your account is ready" in post("register", name="Librarian", email=email,
                                            password="librarydemo", confirmation="librarydemo")
    assert "incorrect" in post("login", email=email, password="wrong")
    assert "Fines by loan" in post("login", email=email, password="librarydemo", remember="on")
    assert unquote(session.cookies["folio_email"]) == email
    book = dict(title="Workflow book", author="Test Author", isbn="123456789X", genre="Essays", copies="1")
    assert "Book added" in post("add", **book)
    assert "already in the catalog" in post("add", **book)
    filtered = session.get(base, params={"page":"catalog", "q":book["isbn"], "genre":"Essays"}, timeout=5).text
    book_id = re.search(r'page=edit&amp;id=(\d+)', filtered)[1]
    assert "Pride and Prejudice" not in filtered
    book["title"] = "Updated title"
    # Edit and delete pages normally get their token from the form at the selected ID.
    def mutate(page, **data):
        url = base + f"?page={page}&id={book_id}"
        token = re.search(r'name="csrf" value="([^"]+)"', session.get(url, timeout=5).text)[1]
        return session.post(url, data=dict(data, csrf=token, book_id=book_id), timeout=5).text
    assert "Book details updated" in mutate("edit", **book)
    assert "Book deleted" in mutate("delete")
    assert "No matching titles" in session.get(base, params={"page":"catalog","q":book["isbn"]}, timeout=5).text
    assert "Book added" in post("add", **book)
    filtered = session.get(base, params={"page":"catalog","q":book["isbn"]}, timeout=5).text
    book_id = re.search(r'page=edit&amp;id=(\d+)', filtered)[1]
    issue = dict(book_id=book_id, borrower="Reader One", member_ref="M-101")
    html = post("issue", **issue)
    assert "Book issued to Reader One" in html
    loan_id = re.search(r'name="loan_id" value="(\d+)"', html)[1]
    assert "All copies" in post("issue", **issue)
    assert "must stay in the catalog" in mutate("delete")
    assert "No overdue fines" in get("fines").text
    sql(f"UPDATE {name}.loans SET issued_on=DATE(UTC_TIMESTAMP()+INTERVAL 330 MINUTE)-INTERVAL 17 DAY, "
        f"due_on=DATE(UTC_TIMESTAMP()+INTERVAL 330 MINUTE)-INTERVAL 3 DAY WHERE id={int(loan_id)}")
    assert "Total ₹15" in get("fines").text
    assert "Return recorded. Fine: ₹15" in post("return", loan_id=loan_id)
    assert "Choose an outstanding loan" in post("return", loan_id=loan_id)
    assert "Total ₹15" in get("fines").text
    assert "1 available" in get("issue").text
    assert "Library overview" in post("logout")
    assert "page=login" in get("return").url
    print("PASS: public pages, account, session, cookie, CRUD, search, issue, return and fines")


if __name__ == "__main__":
    with socket.socket() as probe:
        probe.bind(("127.0.0.1", 0))
        port = probe.getsockname()[1]
    server = None
    try:
        subprocess.run([PHP, "setup.php"], cwd=ROOT, env=env, check=True)
        server = subprocess.Popen([PHP, "-S", f"127.0.0.1:{port}", "-t", "."], cwd=ROOT, env=env,
                                  stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL)
        for attempt in range(50):
            try:
                with socket.create_connection(("127.0.0.1", port), timeout=1):
                    break
            except OSError:
                time.sleep(0.1)
        run(f"http://127.0.0.1:{port}/")
    finally:
        if server:
            server.terminate()
            server.wait()
        sql(f"DROP DATABASE IF EXISTS {name}")
