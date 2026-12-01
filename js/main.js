// Mobile menu, footer year, and the photo gallery (loaded from data/gallery.json).

(function () {
  // Mobile menu
  const toggle = document.querySelector(".menu-toggle");
  const nav = document.querySelector(".nav");
  if (toggle && nav) {
    toggle.addEventListener("click", () => {
      const open = nav.classList.toggle("open");
      toggle.setAttribute("aria-expanded", open);
    });
    nav.querySelectorAll("a").forEach((a) => a.addEventListener("click", () => nav.classList.remove("open")));
  }

  const year = document.getElementById("year");
  if (year) year.textContent = new Date().getFullYear();

  // Gallery
  const grid = document.querySelector("[data-gallery]");
  if (!grid) return;
  const limit = parseInt(grid.dataset.limit || "0", 10);
  const filterBar = document.querySelector("[data-filters]");

  const clean = (p) => (p || "").replace(/^\/+/, ""); // allow "/images/..." or "images/..."
  const esc = (s) => String(s || "").replace(/[&<>"']/g, (c) => ({ "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;" }[c]));

  let all = [];
  let shown = [];
  let current = 0;

  fetch("data/gallery.json", { cache: "no-cache" })
    .then((r) => r.json())
    .then((data) => {
      all = (data.projects || []).filter((p) => p.image);
      buildFilters();
      render("All");
    })
    .catch(() => {
      grid.innerHTML =
        '<p class="gallery-empty">The gallery could not load. If you opened this file directly from your computer, ' +
        "preview it with a local web server instead (see README).</p>";
    });

  function buildFilters() {
    if (!filterBar) return;
    const cats = ["All", ...new Set(all.map((p) => p.category).filter(Boolean))];
    if (cats.length < 3) return; // no point filtering a single category
    filterBar.innerHTML = cats
      .map((c, i) => `<button type="button" aria-pressed="${i === 0}" data-cat="${esc(c)}">${esc(c)}</button>`)
      .join("");
    filterBar.addEventListener("click", (e) => {
      const b = e.target.closest("button");
      if (!b) return;
      filterBar.querySelectorAll("button").forEach((x) => x.setAttribute("aria-pressed", x === b));
      render(b.dataset.cat);
    });
  }

  function render(cat) {
    shown = cat === "All" ? all : all.filter((p) => p.category === cat);
    if (limit) shown = shown.slice(0, limit);
    if (!shown.length) {
      grid.innerHTML = '<p class="gallery-empty">Photos coming soon.</p>';
      return;
    }
    grid.innerHTML = shown
      .map(
        (p, i) => `
      <button class="tile" type="button" data-i="${i}" aria-label="View ${esc(p.title)}">
        <img src="${esc(clean(p.image))}" alt="${esc(p.title)}" loading="lazy">
        <div class="caption"><strong>${esc(p.title)}</strong>
          <span>${esc([p.category, p.location].filter(Boolean).join(" · "))}</span></div>
      </button>`
      )
      .join("");
  }

  // Lightbox
  const lb = document.createElement("div");
  lb.className = "lightbox";
  lb.setAttribute("role", "dialog");
  lb.setAttribute("aria-modal", "true");
  lb.innerHTML = `
    <button class="lb-btn lb-close" aria-label="Close">×</button>
    <button class="lb-btn lb-prev" aria-label="Previous photo">‹</button>
    <figure><img alt=""><figcaption><strong></strong><p></p></figcaption></figure>
    <button class="lb-btn lb-next" aria-label="Next photo">›</button>`;
  document.body.appendChild(lb);
  const lbImg = lb.querySelector("img");
  const lbTitle = lb.querySelector("figcaption strong");
  const lbText = lb.querySelector("figcaption p");

  function show(i) {
    current = (i + shown.length) % shown.length;
    const p = shown[current];
    lbImg.src = clean(p.image);
    lbImg.alt = p.title || "";
    lbTitle.textContent = p.title || "";
    lbText.textContent = [p.location, p.description].filter(Boolean).join(" – ");
  }
  function open(i) { show(i); lb.classList.add("open"); lb.querySelector(".lb-close").focus(); }
  function close() { lb.classList.remove("open"); }

  grid.addEventListener("click", (e) => {
    const t = e.target.closest(".tile");
    if (t) open(parseInt(t.dataset.i, 10));
  });
  lb.querySelector(".lb-close").addEventListener("click", close);
  lb.querySelector(".lb-prev").addEventListener("click", () => show(current - 1));
  lb.querySelector(".lb-next").addEventListener("click", () => show(current + 1));
  lb.addEventListener("click", (e) => { if (e.target === lb) close(); });
  document.addEventListener("keydown", (e) => {
    if (!lb.classList.contains("open")) return;
    if (e.key === "Escape") close();
    if (e.key === "ArrowLeft") show(current - 1);
    if (e.key === "ArrowRight") show(current + 1);
  });
})();
