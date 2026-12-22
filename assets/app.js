const menu = document.querySelector("#menu");
menu.addEventListener("click", () => {
  const open = document.querySelector("#navigation").classList.toggle("open");
  menu.setAttribute("aria-expanded", String(open));
});
const confirmation = document.querySelector('[name="confirmation"]');
if (confirmation) {
  const password = confirmation.form.elements.password;
  const validate = () =>
    confirmation.setCustomValidity(
      confirmation.value === password.value
        ? ""
        : "Enter the same password in both fields.",
    );
  password.addEventListener("input", validate);
  confirmation.addEventListener("input", validate);
}

const readerSelect = document.querySelector("#reader-select");
if (readerSelect) {
  function updateBorrower() {
    const walkIn = document.querySelector("#walk-in");
    walkIn.hidden = Boolean(readerSelect.value);
    walkIn.querySelectorAll("input").forEach(input => {
      input.required = !walkIn.hidden;
      input.disabled = walkIn.hidden;
    });
  }
  readerSelect.addEventListener("change", updateBorrower);
  updateBorrower();
}

function loadScript(src) {
  return new Promise((resolve, reject) => {
    const script = document.createElement("script");
    script.src = src;
    script.onload = resolve;
    script.onerror = reject;
    document.head.append(script);
  });
}

function googleEdition(isbn) {
  return new Promise((resolve, reject) => {
    const key = "ISBN:" + isbn;
    const name = "folioBooks" + Date.now();
    const timer = setTimeout(() => reject(new Error("Timeout")), 10000);
    window[name] = data => {
      clearTimeout(timer);
      delete window[name];
      resolve(data[key]);
    };
    loadScript("https://books.google.com/books?bibkeys=" + encodeURIComponent(key)
      + "&jscmd=viewapi&callback=" + name).catch(reject);
  });
}

const lookup = document.querySelector("#lookup");
function publicationLabel(publisher, date) {
  const year = String(date ?? "").match(/\b\d{4}\b/)?.[0];
  return publisher && year ? publisher + " · " + year : "";
}

function fillDetails(details) {
  for (const [name, text] of Object.entries(details)) {
    const input = lookup.form.elements[name];
    if (!input.value && text && text.length <= input.maxLength) {
      input.value = text;
      input.dataset.suggestion = text;
    }
  }
}

if (lookup) {
  document.querySelector("#isbn").addEventListener("input", () => {
    for (const field of lookup.form.querySelectorAll("[data-suggestion]")) {
      if (field.value === field.dataset.suggestion) field.value = "";
      delete field.dataset.suggestion;
    }
    document.querySelector("#lookup-status").textContent = "Look up this ISBN or enter details manually.";
  });
  lookup.addEventListener("click", async () => {
    const field = document.querySelector("#isbn");
    const isbn = field.value.replace(/[\s-]/g, "").toUpperCase();
    const status = document.querySelector("#lookup-status");
    if (!/^(?:\d{9}[\dX]|\d{13})$/.test(isbn)) {
      status.textContent = "Enter a 10- or 13-character ISBN.";
      return;
    }
    field.value = isbn;
    status.textContent = "Looking up this edition…";
    lookup.disabled = true;
    try {
      const response = await fetch("https://www.googleapis.com/books/v1/volumes?q=isbn:" + isbn,
        {signal: AbortSignal.timeout(8000)});
      if (!response.ok) throw new Error("Lookup unavailable");
      const data = await response.json();
      const match = data.items?.find(book => book.volumeInfo.industryIdentifiers?.some(
        entry => entry.identifier === isbn));
      if (!match) throw new Error("No match");
      if (field.value !== isbn) return;
      const info = match.volumeInfo;
      const details = {
        title: info.title,
        author: info.authors?.join(", "),
        genre: info.categories?.[0],
        edition: publicationLabel(info.publisher, info.publishedDate)
      };
      fillDetails(details);
      status.textContent = "Google Books found " + info.title + ". Review the details before saving.";
    } catch {
      const [book, fallback] = await Promise.all([
        googleEdition(isbn).catch(() => undefined),
        fetch("https://openlibrary.org/api/books?format=json&jscmd=data&bibkeys=ISBN:" + isbn,
          {signal: AbortSignal.timeout(8000)})
          .then(response => response.json()).then(data => data["ISBN:" + isbn]).catch(() => undefined)
      ]);
      if (field.value !== isbn) return;
      if (fallback?.title) {
        fillDetails({
          title: fallback.title,
          author: fallback.authors?.map(item => item.name).join(", "),
          edition: publicationLabel(fallback.publishers?.[0]?.name, fallback.publish_date)
        });
        status.textContent = "Open Library supplied the details. Review them and enter a genre. "
          + (book ? "Google Books recognizes this ISBN." : "Google Books access is unconfirmed.");
        return;
      }
      status.textContent = book
        ? "Google Books recognizes this ISBN. Autofill is unavailable. Enter the book details manually."
        : "Could not retrieve a matching edition. You can still save the book manually.";
    } finally {
      lookup.disabled = false;
    }
  });
}

async function openEdition(container) {
  const status = document.querySelector("#preview-status");
  const viewer = document.querySelector("#viewer");
  const isbn = container.dataset.isbn;
  try {
    const book = await googleEdition(isbn);
    if (!book || book.preview === "noview") {
      status.textContent = "Google Books offers no readable pages for this ISBN here. Try another edition.";
      return;
    }
    const link = document.querySelector("#google-link");
    if (/^https:\/\/books\.google\.com\//.test(book.preview_url)) link.href = book.preview_url;
    status.textContent = book.preview === "full" ? "Full book available." : "Selected pages available.";
    if (!book.embeddable) return;
    await loadScript("https://www.google.com/books/jsapi.js");
    google.books.load();
    google.books.setOnLoadCallback(() => {
      viewer.hidden = false;
      new google.books.DefaultViewer(viewer).load("ISBN:" + isbn, () => {
        viewer.hidden = true;
        status.textContent = "Open Google Books to check access to this edition.";
      });
    });
  } catch {
    status.textContent = "Preview service unavailable. Check this edition directly on Google Books.";
  }
}
const edition = document.querySelector(".reading");
if (edition) openEdition(edition);

// Refresh the in-app inbox on the next India calendar day, even for an open tab.
const dashboard = document.querySelector("[data-library-date]");
if (dashboard) {
  const localDate = new Intl.DateTimeFormat("sv-SE", {timeZone:"Asia/Kolkata"});
  setInterval(() => {
    if (localDate.format(new Date()) !== dashboard.dataset.libraryDate) location.reload();
  }, 60000);
}

if ("IntersectionObserver" in window && !matchMedia("(prefers-reduced-motion: reduce)").matches) {
  const observer = new IntersectionObserver(entries => {
    for (const entry of entries) {
      if (entry.isIntersecting) {
        entry.target.classList.add("arrive");
        observer.unobserve(entry.target);
      }
    }
  });
  document.querySelectorAll(".book-card,.desk-row,.metrics > div,.panel").forEach(item => observer.observe(item));
}

const invite = document.querySelector("#staff-invite");
if (invite) {
  const librarian = document.querySelector('input[name="role"][value="librarian"]');
  const updateInvite = () => {
    invite.hidden = !librarian.checked;
    invite.querySelector("input").required = librarian.checked;
  };
  librarian.form.addEventListener("change", updateInvite);
  updateInvite();
}

// Refresh only data sections, keeping search text, filters and scroll position.
const regions = [...document.querySelectorAll("[data-sync]")];
if (regions.length) {
  const previous = new Map(regions.map(region => [region, region.innerHTML]));
  let pending = false;
  async function refreshLibrary() {
    if (pending || document.hidden) return;
    pending = true;
    try {
      const url = new URL(location.href);
      if (document.querySelector("[data-library-date]")) url.searchParams.set("page", "dashboard");
      const response = await fetch(url, {cache: "no-store", signal: AbortSignal.timeout(8000)});
      if (!response.ok) return;
      const snapshot = new DOMParser().parseFromString(await response.text(), "text/html");
      const sessionToken = page => page.querySelector("header [name=csrf]")?.value;
      if (sessionToken(snapshot) !== sessionToken(document)) {
        location.replace(response.url);
        return;
      }
      for (const region of regions) {
        const fresh = snapshot.querySelector('[data-sync="' + region.dataset.sync + '"]');
        if (!fresh || previous.get(region) === fresh.innerHTML) continue;
        previous.set(region, fresh.innerHTML);
        region.replaceChildren(...fresh.childNodes);
      }
    } catch {
      // Keep the current view during a temporary connection failure.
    } finally {
      pending = false;
    }
  }
  setInterval(refreshLibrary, 5000);
  document.addEventListener("visibilitychange", refreshLibrary);
}
