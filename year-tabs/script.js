/* =========================================================
   YEAR DATA
   Add / edit cards for each year here.
   Each year can have ANY number of cards (0, 5, 10, ...).
   card = { image: "path or URL", name: "Full Name", date: "YYYY-MM-DD" }
   ========================================================= */
const START_YEAR = 2011;
const END_YEAR = 2027;

const cardsByYear = {
  2011: [
    { image: "https://picsum.photos/seed/ali/400", name: "Ali Raza",      date: "2011-02-14" },
    { image: "https://picsum.photos/seed/sara/400", name: "Sara Khan",    date: "2011-05-09" },
    { image: "https://picsum.photos/seed/umar/400", name: "Umar Farooq",  date: "2011-08-21" },
    { image: "https://picsum.photos/seed/hina/400", name: "Hina Malik",   date: "2011-11-03" },
    { image: "https://picsum.photos/seed/bilal/400", name: "Bilal Ahmed", date: "2011-12-18" },
  ],
  2012: [
    { image: "https://picsum.photos/seed/ayesha/400", name: "Ayesha Siddiqui", date: "2012-01-10" },
    { image: "https://picsum.photos/seed/hamza/400",  name: "Hamza Qureshi",   date: "2012-03-22" },
    { image: "https://picsum.photos/seed/fatima/400", name: "Fatima Noor",     date: "2012-06-30" },
  ],
  // Years you don't define here are filled with demo data below.
  // Set a year to [] to show the "no cards" message.
  2020: [],
};

/* ---- Demo data generator (delete this block when you add real data) ---- */
(function fillDemoData() {
  const first = ["Ahmed", "Zara", "Usman", "Maryam", "Danish", "Iqra", "Saad", "Nida", "Faisal", "Amna", "Hassan", "Rabia"];
  const last  = ["Khan", "Shah", "Butt", "Chaudhry", "Mirza", "Javed", "Iqbal", "Hussain", "Sheikh", "Akhtar"];
  for (let y = START_YEAR; y <= END_YEAR; y++) {
    if (cardsByYear[y]) continue;
    const count = 3 + ((y * 7) % 8);              // varies between 3 and 10
    cardsByYear[y] = Array.from({ length: count }, (_, i) => {
      const name = `${first[(y + i * 3) % first.length]} ${last[(y * 2 + i) % last.length]}`;
      const m = String(((i * 2 + y) % 12) + 1).padStart(2, "0");
      const d = String(((i * 5 + y) % 28) + 1).padStart(2, "0");
      return { image: `https://picsum.photos/seed/${y}-${i}/400`, name, date: `${y}-${m}-${d}` };
    });
  }
})();

/* =========================================================
   UI LOGIC
   ========================================================= */
const years = [];
for (let y = START_YEAR; y <= END_YEAR; y++) years.push(y);

const track    = document.getElementById("yearTrack");
const grid     = document.getElementById("cardGrid");
const info     = document.getElementById("yearInfo");
const prevBtn  = document.getElementById("prevBtn");
const nextBtn  = document.getElementById("nextBtn");

// Start on the current year if it is in range, otherwise the first year
const thisYear = new Date().getFullYear();
let currentIndex = years.includes(thisYear) ? years.indexOf(thisYear) : 0;

const calendarIcon =
  '<svg viewBox="0 0 24 24" width="16" height="16" aria-hidden="true"><rect x="3" y="5" width="18" height="16" rx="2" fill="none" stroke="currentColor" stroke-width="2"/><path d="M3 10h18M8 3v4M16 3v4" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg>';

function formatDate(str) {
  const dt = new Date(str + "T00:00:00");
  if (isNaN(dt)) return str; // allow free-text dates too
  return dt.toLocaleDateString("en-GB", { day: "2-digit", month: "short", year: "numeric" });
}

// Fallback image with the person's initials if the photo fails to load
function initialsImage(name) {
  const initials = name.split(" ").map(w => w[0]).join("").slice(0, 2).toUpperCase();
  const svg = `<svg xmlns="http://www.w3.org/2000/svg" width="400" height="400"><rect width="100%" height="100%" fill="#d3dbec"/><text x="50%" y="54%" font-family="Arial" font-size="140" font-weight="bold" fill="#002060" text-anchor="middle" dominant-baseline="middle">${initials}</text></svg>`;
  return "data:image/svg+xml;charset=utf-8," + encodeURIComponent(svg);
}

function escapeHTML(s) {
  return String(s).replace(/[&<>"']/g, c => ({ "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;" }[c]));
}

function buildTabs() {
  track.innerHTML = years
    .map((y, i) => `<button class="year-tab" role="tab" data-index="${i}" aria-selected="false">${y}</button>`)
    .join("");

  track.addEventListener("click", e => {
    const tab = e.target.closest(".year-tab");
    if (tab) selectYear(Number(tab.dataset.index));
  });
}

function renderCards(year) {
  const cards = cardsByYear[year] || [];
  info.innerHTML = `Showing <strong>${cards.length}</strong> ${cards.length === 1 ? "card" : "cards"} for <strong>${year}</strong>`;

  if (!cards.length) {
    grid.innerHTML = `<div class="empty-state">No cards available for ${year}.</div>`;
    return;
  }

  grid.innerHTML = cards.map((c, i) => `
    <article class="card" style="animation-delay:${i * 50}ms">
      <img class="card-img" src="${escapeHTML(c.image)}" alt="${escapeHTML(c.name)}" loading="lazy"
           data-name="${escapeHTML(c.name)}">
      <div class="card-body">
        <h3 class="card-name">${escapeHTML(c.name)}</h3>
        <span class="card-date">${calendarIcon}${escapeHTML(formatDate(c.date))}</span>
      </div>
    </article>`).join("");

  grid.querySelectorAll(".card-img").forEach(img => {
    img.addEventListener("error", () => { img.src = initialsImage(img.dataset.name); }, { once: true });
  });
}

function selectYear(index) {
  currentIndex = Math.max(0, Math.min(years.length - 1, index));

  track.querySelectorAll(".year-tab").forEach((tab, i) => {
    const active = i === currentIndex;
    tab.classList.toggle("active", active);
    tab.setAttribute("aria-selected", active);
    tab.tabIndex = active ? 0 : -1;
  });

  // Keep the active tab centred in the bar
  const activeTab = track.children[currentIndex];
  track.scrollLeft = activeTab.offsetLeft - track.clientWidth / 2 + activeTab.clientWidth / 2;

  prevBtn.disabled = currentIndex === 0;
  nextBtn.disabled = currentIndex === years.length - 1;

  renderCards(years[currentIndex]);
}

prevBtn.addEventListener("click", () => selectYear(currentIndex - 1));
nextBtn.addEventListener("click", () => selectYear(currentIndex + 1));

// Keyboard: left/right arrows when the tab bar has focus
track.addEventListener("keydown", e => {
  if (e.key === "ArrowLeft")  { selectYear(currentIndex - 1); track.children[currentIndex].focus(); }
  if (e.key === "ArrowRight") { selectYear(currentIndex + 1); track.children[currentIndex].focus(); }
});

buildTabs();
selectYear(currentIndex);
