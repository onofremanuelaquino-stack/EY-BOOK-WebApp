const STORAGE_KEYS = {
  products: "eybook.products.v1",
  bookings: "eybook.bookings.v1",
  user: "eybook.user.v1",
  messages: "eybook.messages.v1",
  theme: "eybook.theme.v1"
};

const initialProduct = {
  id: "canon-eos-600d",
  name: "Canon EOS 600D DSLR",
  rate: 350,
  image: "assets/camera_canon_eos.png",
  category: "DSLR",
  rating: "4.0",
  reviews: 241,
  inclusions: [
    "Camera bag (box type)",
    "Canon camera strap",
    "Kingston 64 GB SD card",
    "3-in-2 card reader",
    "Two batteries with charger",
    "Lighting reflector"
  ]
};

function readStorage(key, fallback) {
  try {
    const stored = localStorage.getItem(key);
    return stored === null ? fallback : JSON.parse(stored);
  } catch (error) {
    console.error(`Unable to read EyBook data (${key}).`, error);
    return fallback;
  }
}

function writeStorage(key, value) {
  try {
    localStorage.setItem(key, JSON.stringify(value));
    return true;
  } catch (error) {
    console.error(`Unable to save EyBook data (${key}).`, error);
    showToast("Couldn't save this change in your browser. Check available storage and try again.");
    return false;
  }
}

const state = {
  page: "home",
  adminTab: "overview",
  query: "",
  productId: initialProduct.id,
  selectedProductId: initialProduct.id,
  selectedStart: null,
  selectedEnd: null,
  calendarMonth: new Date(new Date().getFullYear(), new Date().getMonth(), 1),
  editingProductId: null,
  showInventoryForm: false,
  transactionFilter: "All",
  products: readStorage(STORAGE_KEYS.products, [initialProduct]),
  bookings: readStorage(STORAGE_KEYS.bookings, []),
  user: readStorage(STORAGE_KEYS.user, null),
  mobileMenuOpen: false,
  theme: readStorage(STORAGE_KEYS.theme, "light"),
  messages: readStorage(STORAGE_KEYS.messages, [
    { from: "owner", text: "Hi! Let us know if you have any questions about your rental." }
  ])
};

state.theme = state.theme === "dark" ? "dark" : "light";

function applyTheme() {
  document.documentElement.dataset.theme = state.theme;
  document.querySelector('meta[name="theme-color"]').content = state.theme === "dark" ? "#181515" : "#681416";
}

applyTheme();

const app = document.querySelector("#app");
let toastTimer;

function escapeHtml(value = "") {
  return String(value).replace(/[&<>"']/g, (character) => ({
    "&": "&amp;",
    "<": "&lt;",
    ">": "&gt;",
    '"': "&quot;",
    "'": "&#39;"
  })[character]);
}

function formatPeso(value) {
  return `₱${Number(value).toLocaleString("en-PH")}`;
}

function getProduct(id = state.productId) {
  return state.products.find((product) => product.id === id);
}

function saveCollection(key, collection) {
  return writeStorage(key, collection);
}

function showToast(message) {
  const toast = document.querySelector("#toast");
  if (!toast) return;
  toast.textContent = message;
  toast.classList.add("visible");
  clearTimeout(toastTimer);
  toastTimer = setTimeout(() => toast.classList.remove("visible"), 3400);
}

function header() {
  const user = state.user;
  const action = user
    ? `<div class="user-chip"><span class="user-avatar">${escapeHtml((user.name || user.email || "E").slice(0, 1).toUpperCase())}</span><span>${escapeHtml(user.name || user.email)}</span></div>
       <button class="button button-outline button-small" data-action="logout">Sign out</button>`
    : `<button class="button button-primary button-small" data-action="navigate" data-page="login">Sign in</button>`;
  return `<header class="site-header">
    <div class="header-inner">
      <a class="brand" href="#" data-action="navigate" data-page="home" aria-label="EyBook home">
        <img src="assets/eycam_logo.png" alt="">
        <span class="brand-word">Ey<span>Book</span></span>
      </a>
      <nav class="main-nav" aria-label="Main navigation">
        <button data-action="navigate" data-page="home">Explore cameras</button>
        <button data-action="navigate" data-page="bookings">My bookings</button>
        <button data-action="navigate" data-page="messages">Messages</button>
      </nav>
      <div class="header-actions">
        <button class="icon-button theme-toggle" data-action="theme-toggle" aria-label="Switch to ${state.theme === "dark" ? "light" : "dark"} mode" title="Switch to ${state.theme === "dark" ? "light" : "dark"} mode">${state.theme === "dark" ? "☀" : "☾"}</button>
        <button class="header-link" data-action="admin">Admin</button>
        ${action}
        <button class="icon-button mobile-menu-button" data-action="mobile-menu" aria-label="Open navigation">☰</button>
      </div>
      ${state.mobileMenuOpen ? `<div class="mobile-menu-panel">
        <button data-action="navigate" data-page="home">Explore cameras</button>
        <button data-action="navigate" data-page="bookings">My bookings</button>
        <button data-action="navigate" data-page="messages">Messages</button>
        <button data-action="navigate" data-page="profile">Profile</button>
        <button data-action="admin">Admin</button>
      </div>` : ""}
    </div>
  </header>`;
}

function mobileNav() {
  if (state.page === "login" || state.page === "signup" || state.page === "admin") return "";
  const items = [
    ["home", "⌂", "Explore"],
    ["bookings", "▣", "Bookings"],
    ["messages", "✉", "Messages"],
    ["profile", "○", "Profile"]
  ];
  return `<nav class="mobile-nav" aria-label="Mobile navigation">${items.map(([page, icon, label]) =>
    `<button class="${state.page === page || (state.page === "detail" && page === "home") || (state.page === "booking" && page === "home") ? "active" : ""}" data-action="navigate" data-page="${page}">
      <span class="nav-icon" aria-hidden="true">${icon}</span>${label}
    </button>`).join("")}</nav>`;
}

function footer() {
  return `<footer class="footer">EyBook · Camera rentals in Daet, Camarines Norte · Booking information is saved on this browser</footer>`;
}

function productCard(product) {
  return `<article class="camera-card">
    <div class="camera-image">
      <span class="tag">${escapeHtml(product.category || "Camera")}</span>
      <img src="${escapeHtml(product.image || initialProduct.image)}" alt="${escapeHtml(product.name)}">
    </div>
    <div class="camera-info">
      <h3>${escapeHtml(product.name)}</h3>
      <div class="camera-meta"><span class="stars" aria-label="${escapeHtml(product.rating || "New")} out of 5">★★★★★</span><strong>${escapeHtml(product.rating || "New")}</strong><span>(${Number(product.reviews) || 0} reviews)</span></div>
      <div class="camera-foot">
        <div class="price">${formatPeso(product.rate)} <small>/ day</small></div>
        <button class="button button-primary button-small" data-action="detail" data-id="${escapeHtml(product.id)}">View details <span aria-hidden="true">→</span></button>
      </div>
    </div>
  </article>`;
}

function homePage() {
  const query = state.query.trim().toLowerCase();
  const products = state.products.filter((product) => product.name.toLowerCase().includes(query));
  return `<main class="page-shell">
    <section class="hero">
      <div class="hero-copy">
        <p class="eyebrow">Good gear. Great memories.</p>
        <h1>Make room for the moments that matter.</h1>
        <p>Find the right camera for your next adventure. Simple local rentals, clear daily rates, and a real person to help.</p>
        <button class="button button-light" data-action="scroll-catalog">Explore cameras <span aria-hidden="true">↓</span></button>
      </div>
      <div class="hero-art"><img src="assets/canon_eos_600_d.png" alt="Canon EOS DSLR camera"></div>
    </section>
    <section id="catalog">
      <div class="section-heading">
        <div><h2>Find your camera</h2><p>Choose your gear and check the dates that work for you.</p></div>
        <span class="camera-meta">${state.products.length} ${state.products.length === 1 ? "camera" : "cameras"} available</span>
      </div>
      <div class="catalog-toolbar">
        <label class="search-box"><span aria-hidden="true">⌕</span><input type="search" data-search placeholder="Search cameras" value="${escapeHtml(state.query)}" aria-label="Search cameras"></label>
      </div>
      <div class="camera-grid">${products.length ? products.map(productCard).join("") : `<div class="empty-state">No cameras match that search. Try another name.</div>`}</div>
    </section>
    <section class="trust-row" aria-label="Rental benefits">
      <div class="trust-item"><span class="trust-icon" aria-hidden="true">✓</span><div><strong>Clear daily pricing</strong><span>Know the rental cost before you book.</span></div></div>
      <div class="trust-item"><span class="trust-icon" aria-hidden="true">⌖</span><div><strong>Local pickup</strong><span>Rent with EY Cameras in Daet.</span></div></div>
      <div class="trust-item"><span class="trust-icon" aria-hidden="true">♡</span><div><strong>Ready for your story</strong><span>Accessories are included with your camera.</span></div></div>
    </section>
  </main>${footer()}`;
}

function detailPage() {
  const product = getProduct();
  if (!product) return `<main class="page-shell"><div class="empty-state">This camera is no longer listed. <button class="button button-quiet" data-action="navigate" data-page="home">Back to cameras</button></div></main>`;
  const inclusions = Array.isArray(product.inclusions) ? product.inclusions : [];
  return `<main class="page-shell">
    <div class="breadcrumb"><button data-action="navigate" data-page="home">Explore cameras</button><span>›</span><span>${escapeHtml(product.name)}</span></div>
    <div class="detail-layout">
      <div class="detail-photo"><img src="${escapeHtml(product.image || initialProduct.image)}" alt="${escapeHtml(product.name)}"></div>
      <section class="detail-copy">
        <p class="eyebrow" style="color:var(--wine-soft)">Camera rental · Daet</p>
        <h1>${escapeHtml(product.name)}</h1>
        <div class="rating-line"><span class="stars">★★★★★</span><strong>${escapeHtml(product.rating || "New")}</strong><span>${Number(product.reviews) || 0} ratings</span></div>
        <div class="detail-price">${formatPeso(product.rate)} <small>/ day</small></div>
        <p class="camera-meta">A reliable DSLR for portraits, gatherings, and everyday adventures.</p>
        <h3>Included with your rental</h3>
        <ul class="inclusion-list">${inclusions.map((item) => `<li>${escapeHtml(item)}</li>`).join("")}</ul>
        <div class="notice-box">Optional add-ons: Google Drive photo copy (+₱50) and an extra rental hour (+₱25). Final availability is confirmed by the owner.</div>
        <div class="detail-actions">
          <button class="button button-primary" data-action="book" data-id="${escapeHtml(product.id)}">Check available dates</button>
          <button class="button button-outline" data-action="navigate" data-page="home">Back</button>
        </div>
        <div class="detail-review"><strong>Rated ${escapeHtml(product.rating || "New")} by local renters</strong><p>See what’s included, choose your dates, and send a booking request. The owner will confirm availability with you.</p></div>
      </section>
    </div>
  </main>${footer()}`;
}

function dateKey(date) {
  return `${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, "0")}-${String(date.getDate()).padStart(2, "0")}`;
}

function localDateFromKey(key) {
  const [year, month, day] = key.split("-").map(Number);
  return new Date(year, month - 1, day);
}

function prettyDate(key) {
  if (!key) return "Select a date";
  return localDateFromKey(key).toLocaleDateString("en-PH", { day: "numeric", month: "short", year: "numeric" });
}

function rentalDays() {
  if (!state.selectedStart || !state.selectedEnd) return state.selectedStart ? 1 : 0;
  const start = localDateFromKey(state.selectedStart);
  const end = localDateFromKey(state.selectedEnd);
  return Math.round((end - start) / 86400000) + 1;
}

function renderCalendar() {
  const month = state.calendarMonth;
  const first = new Date(month.getFullYear(), month.getMonth(), 1);
  const count = new Date(month.getFullYear(), month.getMonth() + 1, 0).getDate();
  const minMonth = new Date(new Date().getFullYear(), new Date().getMonth(), 1);
  const today = new Date();
  today.setHours(0, 0, 0, 0);
  const cells = ["<span class='weekday'>SUN</span>", "<span class='weekday'>MON</span>", "<span class='weekday'>TUE</span>", "<span class='weekday'>WED</span>", "<span class='weekday'>THU</span>", "<span class='weekday'>FRI</span>", "<span class='weekday'>SAT</span>"];
  for (let blank = 0; blank < first.getDay(); blank += 1) cells.push(`<span class="day-empty" aria-hidden="true"></span>`);
  for (let day = 1; day <= count; day += 1) {
    const date = new Date(month.getFullYear(), month.getMonth(), day);
    const key = dateKey(date);
    const selected = key === state.selectedStart || key === state.selectedEnd;
    const start = state.selectedStart ? localDateFromKey(state.selectedStart) : null;
    const end = state.selectedEnd ? localDateFromKey(state.selectedEnd) : null;
    const inRange = start && end && date > start && date < end;
    const isToday = date.getTime() === today.getTime();
    const disabled = date < today;
    const classes = ["day-button", selected ? "selected" : "", inRange ? "in-range" : "", isToday ? "today" : ""].filter(Boolean).join(" ");
    cells.push(`<button class="${classes}" type="button" data-action="select-date" data-date="${key}" ${disabled ? "disabled" : ""} aria-label="${date.toLocaleDateString("en-PH", { dateStyle: "full" })}${selected ? ", selected" : ""}">${day}</button>`);
  }
  return `<div class="calendar" role="grid" aria-label="${month.toLocaleDateString("en-PH", { month: "long", year: "numeric" })}">${cells.join("")}</div>`;
}

function bookingCalendarPage() {
  const product = getProduct();
  if (!product) return `<main class="page-shell"><div class="empty-state">Camera not found. <button class="button button-quiet" data-action="navigate" data-page="home">Back to cameras</button></div></main>`;
  const days = rentalDays();
  const total = days * Number(product.rate);
  const prevDisabled = state.calendarMonth <= new Date(new Date().getFullYear(), new Date().getMonth(), 1);
  return `<main class="page-shell">
    <div class="breadcrumb"><button data-action="navigate" data-page="home">Explore cameras</button><span>›</span><button data-action="detail" data-id="${escapeHtml(product.id)}">${escapeHtml(product.name)}</button><span>›</span><span>Choose dates</span></div>
    <div class="booking-heading"><h1 class="page-title">Choose your rental dates</h1><p>Select a start and end date. Rentals can be up to 7 days.</p></div>
    <div class="booking-layout">
      <section class="panel">
        <div class="panel-heading"><h2>Select dates</h2>
          <div class="month-control"><button data-action="month" data-change="-1" aria-label="Previous month" ${prevDisabled ? "disabled" : ""}>‹</button><span>${state.calendarMonth.toLocaleDateString("en-PH", { month: "long", year: "numeric" })}</span><button data-action="month" data-change="1" aria-label="Next month">›</button></div>
        </div>
        ${renderCalendar()}
        <div class="calendar-legend"><span><i class="legend-dot open"></i>Available to request</span><span><i class="legend-dot today"></i>Today</span><span><i class="legend-dot"></i>Selected</span></div>
        <div class="range-summary">
          <div class="date-value"><span>Pickup date</span><strong>${prettyDate(state.selectedStart)}</strong></div>
          <div class="date-value"><span>Return date</span><strong>${prettyDate(state.selectedEnd)}</strong></div>
        </div>
        <p class="summary-note">All future dates can be requested. The owner will confirm availability before your booking is finalized.</p>
      </section>
      <aside class="panel rental-summary">
        <div class="summary-product"><img src="${escapeHtml(product.image || initialProduct.image)}" alt=""><div><strong>${escapeHtml(product.name)}</strong><span>${formatPeso(product.rate)} per day</span></div></div>
        <div class="summary-row"><span>Rental duration</span><strong>${days ? `${days} ${days === 1 ? "day" : "days"}` : "—"}</strong></div>
        <div class="summary-row"><span>Rental subtotal</span><strong>${formatPeso(total)}</strong></div>
        <div class="summary-row total"><span>Estimated total</span><strong>${formatPeso(total)}</strong></div>
        <p class="summary-note">Add-ons and payment method are selected on the next step. This is a request, not a confirmed reservation.</p>
        <button class="button button-primary full-width" data-action="continue-booking" ${!state.selectedStart || !state.selectedEnd ? "disabled" : ""}>Continue to booking <span aria-hidden="true">→</span></button>
      </aside>
    </div>
  </main>${footer()}`;
}

function checkoutPage() {
  const product = getProduct();
  if (!product || !state.selectedStart || !state.selectedEnd) {
    state.page = product ? "calendar" : "home";
    return product ? bookingCalendarPage() : homePage();
  }
  const days = rentalDays();
  const renter = state.user || {};
  return `<main class="page-shell">
    <div class="breadcrumb"><button data-action="navigate" data-page="calendar">Choose dates</button><span>›</span><span>Booking details</span></div>
    <div class="booking-heading"><h1 class="page-title">Booking details</h1><p>Review your rental and send a request to EY Cameras.</p></div>
    <form id="checkout-form">
      <div class="booking-layout">
        <div>
          <section class="panel">
            <div class="panel-heading"><h2>Renter information</h2><span class="camera-meta">Required for booking</span></div>
            <div class="checkout-grid">
              <div class="field"><label for="renter-name">Full name</label><input id="renter-name" name="name" required autocomplete="name" value="${escapeHtml(renter.name || "")}" placeholder="Your full name"></div>
              <div class="field"><label for="renter-phone">Phone number</label><input id="renter-phone" name="phone" required autocomplete="tel" inputmode="tel" value="${escapeHtml(renter.phone || "")}" placeholder="09xx xxx xxxx"></div>
              <div class="field full"><label for="renter-email">Email address</label><input id="renter-email" name="email" type="email" required autocomplete="email" value="${escapeHtml(renter.email || "")}" placeholder="you@example.com"></div>
            </div>
          </section>
          <section class="panel">
            <div class="panel-heading"><h2>Optional add-ons</h2><span class="camera-meta">Choose any</span></div>
            <div class="addon-list">
              <div class="choice-row"><label><input type="checkbox" name="gdrive" data-addon> Google Drive photo copy</label><span>+₱50</span></div>
              <div class="choice-row"><label><input type="checkbox" name="extraHour" data-addon> Add 1 extra rental hour</label><span>+₱25</span></div>
            </div>
          </section>
          <section class="panel">
            <div class="panel-heading"><h2>Payment method</h2></div>
            <div class="payment-options">
              <label class="payment-option"><input type="radio" name="payment" value="GCash" checked> GCash</label>
              <label class="payment-option"><input type="radio" name="payment" value="Cash on pickup"> Cash on pickup</label>
              <label class="payment-option"><input type="radio" name="payment" value="Bank transfer"> Bank transfer</label>
            </div>
          </section>
        </div>
        <aside class="panel rental-summary">
          <div class="panel-heading"><h2>Booking summary</h2></div>
          <div class="summary-product"><img src="${escapeHtml(product.image || initialProduct.image)}" alt=""><div><strong>${escapeHtml(product.name)}</strong><span>${prettyDate(state.selectedStart)} – ${prettyDate(state.selectedEnd)}</span></div></div>
          <div class="summary-row"><span>${formatPeso(product.rate)} × ${days} ${days === 1 ? "day" : "days"}</span><strong>${formatPeso(days * Number(product.rate))}</strong></div>
          <div class="summary-row"><span>Selected add-ons</span><strong id="addon-total">${formatPeso(0)}</strong></div>
          <div class="summary-row total"><span>Estimated total</span><strong id="checkout-total">${formatPeso(days * Number(product.rate))}</strong></div>
          <p class="summary-note">Your booking remains pending until the owner confirms the dates. No payment is processed on this website.</p>
          <button class="button button-primary full-width" type="submit">Send booking request</button>
        </aside>
      </div>
    </form>
  </main>${footer()}`;
}

function confirmationPage() {
  const booking = state.bookings[0];
  if (!booking) {
    state.page = "bookings";
    return transactionsPage();
  }
  return `<main class="page-shell">
    <section class="success-panel">
      <div class="success-icon" aria-hidden="true">✓</div>
      <p class="eyebrow" style="color:var(--green)">Request sent</p>
      <h1>Your booking request is in.</h1>
      <p>EY Cameras will review your dates and get in touch to confirm availability. This request is saved on this browser only.</p>
      <div class="success-details">
        <div><span>Camera</span><strong>${escapeHtml(booking.productName)}</strong></div>
        <div><span>Rental dates</span><strong>${prettyDate(booking.start)} – ${prettyDate(booking.end)}</strong></div>
        <div><span>Payment method</span><strong>${escapeHtml(booking.payment)}</strong></div>
        <div><span>Estimated total</span><strong>${formatPeso(booking.total)}</strong></div>
        <div><span>Status</span><strong>Pending owner confirmation</strong></div>
      </div>
      <button class="button button-primary" data-action="navigate" data-page="bookings">View my bookings</button>
      <button class="button button-quiet" data-action="navigate" data-page="home">Back to cameras</button>
    </section>
  </main>${footer()}`;
}

function transactionsPage() {
  const filtered = state.transactionFilter === "All"
    ? state.bookings
    : state.bookings.filter((booking) => booking.status === state.transactionFilter);
  const cards = filtered.map((booking) => `<article class="booking-card">
    <img src="${escapeHtml(booking.image || initialProduct.image)}" alt="">
    <div><h3>${escapeHtml(booking.productName)}</h3><p>${prettyDate(booking.start)} – ${prettyDate(booking.end)} · ${booking.days} ${booking.days === 1 ? "day" : "days"}</p><span class="status-pill">${escapeHtml(booking.status)}</span></div>
    <div class="booking-card-total">${formatPeso(booking.total)}<small>${escapeHtml(booking.payment)}</small></div>
  </article>`).join("");
  return `<main class="page-shell">
    <div class="section-heading"><div><h1 class="page-title">My bookings</h1><p>Track your booking requests and rental history.</p></div></div>
    <div class="subnav" role="tablist" aria-label="Booking status">${["All", "Pending", "Confirmed", "Completed"].map((filter) => `<button role="tab" aria-selected="${state.transactionFilter === filter}" class="${state.transactionFilter === filter ? "active" : ""}" data-action="booking-filter" data-filter="${filter}">${filter}${filter === "All" ? ` (${state.bookings.length})` : ""}</button>`).join("")}</div>
    <div class="booking-list">${cards || `<div class="empty-state">No ${state.transactionFilter === "All" ? "" : state.transactionFilter.toLowerCase() + " "}bookings yet. Your booking requests will show up here.<br><br><button class="button button-primary button-small" data-action="navigate" data-page="home">Explore cameras</button></div>`}</div>
  </main>${footer()}`;
}

function messagesPage() {
  return `<main class="page-shell">
    <div class="section-heading"><div><h1 class="page-title">Messages</h1><p>Chat with EY Cameras about your rental.</p></div></div>
    <section class="message-layout">
      <aside class="message-sidebar"><h3>Your conversations</h3><div class="contact-card"><strong>EY Cameras</strong><span>Rental support · Daet</span></div></aside>
      <div class="chat-panel">
        <div class="chat-header">EY Cameras <span style="float:right;color:var(--green)">● Available</span></div>
        <div class="chat-history" id="chat-history">${state.messages.map((message) => `<div class="chat-bubble ${message.from === "you" ? "outgoing" : ""}">${escapeHtml(message.text)}</div>`).join("")}</div>
        <form class="chat-form" id="chat-form"><input name="message" required maxlength="500" placeholder="Write a message..." aria-label="Write a message"><button class="button button-primary button-small" type="submit">Send</button></form>
      </div>
    </section>
    <p class="summary-note">Messages are stored on this browser and are not delivered to the camera owner.</p>
  </main>${footer()}`;
}

function profilePage() {
  if (!state.user) {
    return `<main class="page-shell"><section class="auth-wrap"><div class="auth-card"><h1>Your EyBook profile</h1><p>Sign in to save your profile details for the booking form.</p><button class="button button-primary full-width" data-action="navigate" data-page="login">Sign in</button></div></section></main>${footer()}`;
  }
  return `<main class="page-shell"><div class="section-heading"><div><h1 class="page-title">Your profile</h1><p>Profile details used for rental requests.</p></div></div>
    <section class="panel" style="max-width:620px"><div class="summary-row"><span>Name</span><strong>${escapeHtml(state.user.name || "—")}</strong></div><div class="summary-row"><span>Email</span><strong>${escapeHtml(state.user.email || "—")}</strong></div><div class="summary-row"><span>Phone</span><strong>${escapeHtml(state.user.phone || "—")}</strong></div><div class="summary-row"><span>Identity verification</span><strong>Not available</strong></div><p class="summary-note">Identity verification is not available on this website.</p><button class="button button-outline button-small" data-action="logout">Sign out</button></section>
  </main>${footer()}`;
}

function authPage() {
  const signup = state.page === "signup";
  return `<main class="page-shell">
    <section class="auth-wrap"><div class="auth-card">
      <p class="eyebrow" style="color:var(--wine-soft)">${signup ? "Get started" : "Welcome back"}</p>
      <h1>${signup ? "Create your account" : "Sign in to EyBook"}</h1>
      <p>${signup ? "Add your renter details for a smoother booking request." : "Sign in to save your renter details on this browser."}</p>
      <form id="auth-form">
        ${signup ? `<div class="field"><label for="auth-name">Full name</label><input id="auth-name" name="name" required autocomplete="name" placeholder="Your full name"></div>` : ""}
        <div class="field"><label for="auth-email">Email or username</label><input id="auth-email" name="email" required autocomplete="username" placeholder="you@example.com"></div>
        ${signup ? `<div class="field"><label for="auth-phone">Phone number</label><input id="auth-phone" name="phone" required autocomplete="tel" placeholder="09xx xxx xxxx"></div>` : ""}
        <div class="field"><label for="auth-password">Password</label><input id="auth-password" name="password" type="password" required autocomplete="${signup ? "new-password" : "current-password"}" placeholder="Enter your password"></div>
        <button class="button button-primary full-width" type="submit">${signup ? "Create account" : "Sign in"}</button>
      </form>
      <p class="auth-switch">${signup ? "Already have an account?" : "New to EyBook?"} <button data-action="auth-switch">${signup ? "Sign in" : "Create an account"}</button></p>
    </div></section>
  </main>${footer()}`;
}

function adminOverview() {
  const pending = state.bookings.filter((booking) => booking.status === "Pending").length;
  const confirmed = state.bookings.filter((booking) => booking.status === "Confirmed").length;
  return `<div class="admin-banner">Changes are saved only in this browser. Listings and booking requests are not shared with the business. There is no live availability or payment processing.</div>
    <div class="stat-grid">
      <div class="stat-card"><span>Active cameras</span><strong>${state.products.length}</strong></div>
      <div class="stat-card"><span>Pending requests</span><strong>${pending}</strong></div>
      <div class="stat-card"><span>Confirmed rentals</span><strong>${confirmed}</strong></div>
    </div>
    <div class="section-heading"><div><h2>Recent booking requests</h2><p>Confirmations are recorded locally for this browser.</p></div><button class="button button-outline button-small" data-action="admin-tab" data-tab="orders">View all</button></div>
    ${adminOrdersTable(state.bookings.slice().reverse().slice(0, 5))}`;
}

function adminOrdersTable(bookings) {
  if (!bookings.length) return `<div class="empty-state">No booking requests yet. Customer requests will appear here.</div>`;
  return `<div class="admin-table-wrap"><table class="admin-table"><thead><tr><th>Camera / renter</th><th>Rental dates</th><th>Total</th><th>Status</th><th>Action</th></tr></thead><tbody>${bookings.map((booking) => `<tr>
    <td>${escapeHtml(booking.productName)}<br><span style="color:var(--muted);font-weight:400">${escapeHtml(booking.name)}</span></td>
    <td>${prettyDate(booking.start)}<br>${prettyDate(booking.end)}</td><td>${formatPeso(booking.total)}</td><td><span class="status-pill">${escapeHtml(booking.status)}</span></td>
    <td><div class="table-actions">${booking.status === "Pending" ? `<button data-action="booking-status" data-id="${escapeHtml(booking.id)}" data-status="Confirmed">Confirm</button>` : ""}<button data-action="booking-status" data-id="${escapeHtml(booking.id)}" data-status="Completed">Complete</button></div></td>
  </tr>`).join("")}</tbody></table></div>`;
}

function inventoryForm() {
  const product = state.products.find((item) => item.id === state.editingProductId);
  return `<section class="panel inventory-form">
    <div class="panel-heading"><h2>${product ? "Edit camera" : "Add a camera"}</h2><button class="button button-quiet button-small" data-action="inventory-form-close">Cancel</button></div>
    <form id="inventory-form">
      <div class="inventory-form-grid">
        <div class="field"><label for="product-name">Camera name</label><input id="product-name" name="name" required value="${escapeHtml(product?.name || "")}" placeholder="Camera model"></div>
        <div class="field"><label for="product-rate">Rate per day (₱)</label><input id="product-rate" name="rate" type="number" min="1" step="1" required value="${escapeHtml(product?.rate || "")}" placeholder="350"></div>
        <div class="field"><label for="product-inclusions">Inclusions (comma separated)</label><input id="product-inclusions" name="inclusions" required value="${escapeHtml((product?.inclusions || []).join(", "))}" placeholder="Camera bag, strap, memory card"></div>
        <button class="button button-primary" type="submit">${product ? "Save changes" : "Add camera"}</button>
      </div>
    </form>
  </section>`;
}

function adminInventory() {
  const selectedProduct = state.products.find((product) => product.id === state.selectedProductId) || state.products[0];
  state.selectedProductId = selectedProduct?.id || null;
  const products = state.products.map((product) => `<tr>
    <td>${escapeHtml(product.name)}</td><td>${formatPeso(product.rate)} / day</td><td>${escapeHtml((product.inclusions || []).slice(0, 2).join(", "))}${product.inclusions?.length > 2 ? "…" : ""}</td>
  </tr>`).join("");
  return `<div class="admin-banner">Camera listings are saved only in this browser. New listings use the default camera image.</div>
    ${state.showInventoryForm ? inventoryForm() : ""}
    <div class="section-heading inventory-heading">
      <div><h2>Camera inventory</h2><p>${state.products.length} ${state.products.length === 1 ? "listing" : "listings"}</p></div>
      <div class="inventory-controls">
        <label class="sr-only" for="selected-product">Select a camera to edit or remove</label>
        <select id="selected-product" class="inventory-select" data-selected-product ${selectedProduct ? "" : "disabled"}>
          ${selectedProduct ? state.products.map((product) => `<option value="${escapeHtml(product.id)}" ${product.id === selectedProduct.id ? "selected" : ""}>${escapeHtml(product.name)}</option>`).join("") : `<option value="">No cameras</option>`}
        </select>
        <button class="button button-primary button-small" data-action="inventory-form-open">＋ Add camera</button>
        <button class="button button-outline button-small" data-action="edit-selected-product" ${selectedProduct ? "" : "disabled"}>Edit</button>
        <button class="button button-outline button-small" data-action="delete-selected-product" ${selectedProduct ? "" : "disabled"}>Remove</button>
      </div>
    </div>
    <div class="admin-table-wrap">${state.products.length ? `<table class="admin-table"><thead><tr><th>Camera</th><th>Rate</th><th>Included items</th></tr></thead><tbody>${products}</tbody></table>` : `<div class="admin-empty">No cameras listed yet.</div>`}</div>`;
}

function adminOrders() {
  return `<div class="admin-banner">Booking status changes are saved only in this browser. Customers are not notified.</div>
    <div class="section-heading"><div><h2>Booking requests</h2><p>Review requests and update their status.</p></div></div>${adminOrdersTable(state.bookings.slice().reverse())}`;
}

function adminPage() {
  const tabs = [["overview", "Overview"], ["inventory", "Manage cameras"], ["orders", "Bookings"]];
  const content = state.adminTab === "inventory" ? adminInventory() : state.adminTab === "orders" ? adminOrders() : adminOverview();
  return `<main class="page-shell">
    <div class="admin-heading"><div><p class="eyebrow" style="color:var(--wine-soft)">EY Cameras · Daet</p><h1 class="page-title">Admin dashboard</h1><p>Manage your rental listings and booking requests.</p></div><button class="button button-outline button-small" data-action="navigate" data-page="home">View customer site</button></div>
    <div class="subnav" role="tablist" aria-label="Admin pages">${tabs.map(([tab, title]) => `<button role="tab" aria-selected="${state.adminTab === tab}" class="${state.adminTab === tab ? "active" : ""}" data-action="admin-tab" data-tab="${tab}">${title}</button>`).join("")}</div>
    ${content}
  </main>${footer()}`;
}

function render() {
  const pages = {
    home: homePage,
    detail: detailPage,
    calendar: bookingCalendarPage,
    booking: checkoutPage,
    confirmation: confirmationPage,
    bookings: transactionsPage,
    messages: messagesPage,
    profile: profilePage,
    login: authPage,
    signup: authPage,
    admin: adminPage
  };
  app.innerHTML = `${header()}${(pages[state.page] || homePage)()}${mobileNav()}`;
  updateCheckoutTotal();
}

function updateCheckoutTotal() {
  if (state.page !== "booking") return;
  const product = getProduct();
  if (!product) return;
  const addonTotal = [...document.querySelectorAll("[data-addon]:checked")].reduce((total, input) => total + (input.name === "gdrive" ? 50 : 25), 0);
  const addonTarget = document.querySelector("#addon-total");
  const totalTarget = document.querySelector("#checkout-total");
  if (addonTarget) addonTarget.textContent = formatPeso(addonTotal);
  if (totalTarget) totalTarget.textContent = formatPeso(rentalDays() * Number(product.rate) + addonTotal);
}

function navigate(page) {
  state.mobileMenuOpen = false;
  state.page = page;
  if (page === "calendar") state.calendarMonth = new Date(new Date().getFullYear(), new Date().getMonth(), 1);
  render();
  window.scrollTo({ top: 0, behavior: "smooth" });
}

function saveUser(user) {
  if (!writeStorage(STORAGE_KEYS.user, user)) return false;
  state.user = user;
  return true;
}

function handleCheckout(form) {
  const product = getProduct();
  const formData = new FormData(form);
  const days = rentalDays();
  const addonTotal = (formData.has("gdrive") ? 50 : 0) + (formData.has("extraHour") ? 25 : 0);
  const booking = {
    id: `booking-${Date.now()}`,
    productId: product.id,
    productName: product.name,
    image: product.image || initialProduct.image,
    start: state.selectedStart,
    end: state.selectedEnd,
    days,
    total: days * Number(product.rate) + addonTotal,
    name: String(formData.get("name")).trim(),
    phone: String(formData.get("phone")).trim(),
    email: String(formData.get("email")).trim(),
    payment: String(formData.get("payment")),
    status: "Pending",
    createdAt: new Date().toISOString()
  };
  const updated = [booking, ...state.bookings];
  if (!saveCollection(STORAGE_KEYS.bookings, updated)) return;
  state.bookings = updated;
  if (state.user) {
    const updatedUser = { ...state.user, name: booking.name, phone: booking.phone, email: booking.email };
    if (writeStorage(STORAGE_KEYS.user, updatedUser)) state.user = updatedUser;
  }
  navigate("confirmation");
}

function handleAuth(form) {
  const data = new FormData(form);
  const isSignup = state.page === "signup";
  const email = String(data.get("email")).trim();
  const password = String(data.get("password"));
  if (state.page === "login" && email.toLowerCase() === "admin" && password === "admin") {
    state.adminTab = "overview";
    navigate("admin");
    showToast("Admin area opened.");
    return;
  }
  const user = isSignup
    ? { name: String(data.get("name")).trim(), email, phone: String(data.get("phone")).trim() }
    : { name: email.includes("@") ? email.split("@")[0] : email, email, phone: "" };
  if (!saveUser(user)) return;
  navigate("home");
  showToast(isSignup ? "Your profile is ready." : "Signed in on this browser.");
}

function handleInventory(form) {
  const data = new FormData(form);
  const name = String(data.get("name")).trim();
  const rate = Number(data.get("rate"));
  const inclusions = String(data.get("inclusions")).split(",").map((item) => item.trim()).filter(Boolean);
  if (!name || !Number.isFinite(rate) || rate <= 0 || !inclusions.length) {
    showToast("Enter a camera name, a valid daily rate, and at least one inclusion.");
    return;
  }
  const existing = state.products.find((product) => product.id === state.editingProductId);
  const product = {
    ...(existing || {}),
    id: existing?.id || `camera-${Date.now()}`,
    name,
    rate,
    inclusions,
    image: existing?.image || initialProduct.image,
    category: existing?.category || "Camera",
    rating: existing?.rating || "New",
    reviews: existing?.reviews || 0
  };
  const updated = existing
    ? state.products.map((item) => item.id === existing.id ? product : item)
    : [...state.products, product];
  if (!saveCollection(STORAGE_KEYS.products, updated)) return;
  state.products = updated;
  state.selectedProductId = product.id;
  state.showInventoryForm = false;
  state.editingProductId = null;
  render();
  showToast(existing ? "Camera listing updated." : "Camera added to your local inventory.");
}

app.addEventListener("click", (event) => {
  const target = event.target.closest("[data-action]");
  if (!target) return;
  const action = target.dataset.action;
  if (action === "navigate") navigate(target.dataset.page);
  if (action === "detail") { state.productId = target.dataset.id; navigate("detail"); }
  if (action === "book") { state.productId = target.dataset.id; state.selectedStart = null; state.selectedEnd = null; navigate("calendar"); }
  if (action === "scroll-catalog") document.querySelector("#catalog")?.scrollIntoView({ behavior: "smooth" });
  if (action === "mobile-menu") {
    state.mobileMenuOpen = !state.mobileMenuOpen;
    render();
  }
  if (action === "theme-toggle") {
    const theme = state.theme === "dark" ? "light" : "dark";
    if (writeStorage(STORAGE_KEYS.theme, theme)) {
      state.theme = theme;
      applyTheme();
      render();
    }
  }
  if (action === "admin") { state.adminTab = "overview"; navigate("admin"); }
  if (action === "logout") {
    try { localStorage.removeItem(STORAGE_KEYS.user); } catch (error) { console.error("Unable to clear the local EyBook profile.", error); }
    state.user = null;
    navigate("home");
    showToast("Signed out.");
  }
  if (action === "auth-switch") navigate(state.page === "signup" ? "login" : "signup");
  if (action === "month") {
    state.calendarMonth.setMonth(state.calendarMonth.getMonth() + Number(target.dataset.change));
    render();
  }
  if (action === "select-date") {
    const chosen = localDateFromKey(target.dataset.date);
    if (!state.selectedStart || state.selectedEnd) {
      state.selectedStart = target.dataset.date;
      state.selectedEnd = null;
    } else {
      const start = localDateFromKey(state.selectedStart);
      const dayCount = Math.round((chosen - start) / 86400000) + 1;
      if (chosen > start && dayCount <= 7) state.selectedEnd = target.dataset.date;
      else {
        state.selectedStart = target.dataset.date;
        state.selectedEnd = null;
        if (dayCount > 7) showToast("The maximum rental period is 7 days.");
      }
    }
    render();
  }
  if (action === "continue-booking") {
    if (!state.selectedStart || !state.selectedEnd) { showToast("Choose a start and end date first."); return; }
    navigate("booking");
  }
  if (action === "booking-filter") { state.transactionFilter = target.dataset.filter; render(); }
  if (action === "admin-tab") { state.adminTab = target.dataset.tab; state.showInventoryForm = false; render(); }
  if (action === "inventory-form-open") { state.editingProductId = null; state.showInventoryForm = true; render(); }
  if (action === "inventory-form-close") { state.editingProductId = null; state.showInventoryForm = false; render(); }
  if (action === "edit-selected-product") {
    if (!state.selectedProductId) return;
    state.editingProductId = state.selectedProductId;
    state.showInventoryForm = true;
    render();
  }
  if (action === "delete-selected-product") {
    const product = getProduct(state.selectedProductId);
    if (!product || !window.confirm(`Remove "${product.name}" from the local inventory?`)) return;
    const updated = state.products.filter((item) => item.id !== product.id);
    if (!saveCollection(STORAGE_KEYS.products, updated)) return;
    state.products = updated;
    state.selectedProductId = updated[0]?.id || null;
    render();
    showToast("Camera removed from local inventory.");
  }
  if (action === "booking-status") {
    const updated = state.bookings.map((booking) => booking.id === target.dataset.id ? { ...booking, status: target.dataset.status } : booking);
    if (!saveCollection(STORAGE_KEYS.bookings, updated)) return;
    state.bookings = updated;
    render();
    showToast(`Booking marked ${target.dataset.status.toLowerCase()}.`);
  }
});

app.addEventListener("input", (event) => {
  if (event.target.matches("[data-search]")) {
    const selectionStart = event.target.selectionStart;
    state.query = event.target.value;
    render();
    const search = document.querySelector("[data-search]");
    search?.focus();
    search?.setSelectionRange(selectionStart, selectionStart);
  }
});

app.addEventListener("change", (event) => {
  if (event.target.matches("[data-addon]")) updateCheckoutTotal();
  if (event.target.matches("[data-selected-product]")) {
    state.selectedProductId = event.target.value || null;
    render();
  }
});

app.addEventListener("submit", (event) => {
  event.preventDefault();
  if (event.target.id === "checkout-form") handleCheckout(event.target);
  if (event.target.id === "auth-form") handleAuth(event.target);
  if (event.target.id === "inventory-form") handleInventory(event.target);
  if (event.target.id === "chat-form") {
    const formData = new FormData(event.target);
    const text = String(formData.get("message")).trim();
    if (!text) return;
    const updated = [...state.messages, { from: "you", text }];
    if (!saveCollection(STORAGE_KEYS.messages, updated)) return;
    state.messages = updated;
    render();
    document.querySelector("#chat-history")?.scrollTo({ top: 9999, behavior: "smooth" });
  }
});

render();
