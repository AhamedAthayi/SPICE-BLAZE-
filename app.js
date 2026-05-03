// ============================================
// SPICE BLAZE - MAIN APP JS
// app.js
// ============================================

const API = 'api.php';
const WHATSAPP_NUMBER = '94771234567'; // Update with your number

// ---- AUTH HELPERS ----
const Auth = {
  get token()  { return localStorage.getItem('sb_token'); },
  get user()   { const u = localStorage.getItem('sb_user'); return u ? JSON.parse(u) : null; },
  set(token, user) { localStorage.setItem('sb_token', token); localStorage.setItem('sb_user', JSON.stringify(user)); },
  clear()      { localStorage.removeItem('sb_token'); localStorage.removeItem('sb_user'); },
  isLoggedIn() { return !!this.token; },
  isAdmin()    { return this.user?.role === 'admin'; }
};

// ---- API HELPER ----
async function apiCall(action, method = 'GET', body = null) {
  const opts = {
    method,
    headers: { 'Content-Type': 'application/json' }
  };
  if (Auth.token) opts.headers['Authorization'] = 'Bearer ' + Auth.token;
  if (body) opts.body = JSON.stringify(body);
  const url = method === 'GET' && body
    ? `${API}?action=${action}&` + new URLSearchParams(body)
    : `${API}?action=${action}`;
  try {
    const res = await fetch(url, opts);
    return await res.json();
  } catch (e) {
    return { error: 'Network error. Please try again.' };
  }
}

// ---- TOAST ----
function showToast(message, type = 'info', duration = 4000) {
  let container = document.getElementById('toast-container');
  if (!container) {
    container = document.createElement('div');
    container.id = 'toast-container';
    document.body.appendChild(container);
  }
  const icons = { success: '✅', error: '❌', info: 'ℹ️', warning: '⚠️' };
  const toast = document.createElement('div');
  toast.className = `toast ${type}`;
  toast.innerHTML = `<span>${icons[type] || 'ℹ️'}</span><span>${message}</span>`;
  container.appendChild(toast);
  setTimeout(() => {
    toast.style.animation = 'slideOut 0.3s ease forwards';
    setTimeout(() => toast.remove(), 300);
  }, duration);
}

// ---- MODAL ----
function openModal(id)  { document.getElementById(id)?.classList.remove('hidden'); }
function closeModal(id) { document.getElementById(id)?.classList.add('hidden'); }
document.addEventListener('click', e => {
  if (e.target.classList.contains('modal-overlay')) {
    e.target.classList.add('hidden');
  }
});

// ---- NAV ACTIVE ----
function setActiveNav() {
  const page = location.pathname.split('/').pop() || 'index.html';
  document.querySelectorAll('.nav-links a').forEach(a => {
    a.classList.toggle('active', a.getAttribute('href') === page);
  });
}

// ---- HAMBURGER ----
function initHamburger() {
  const btn  = document.getElementById('hamburger');
  const menu = document.querySelector('.nav-links');
  if (btn && menu) btn.addEventListener('click', () => menu.classList.toggle('open'));
}

// ---- UPDATE NAV FOR AUTH ----
function updateNavAuth() {
  const loginLink = document.getElementById('nav-login');
  const userMenu  = document.getElementById('nav-user');
  const userName  = document.getElementById('nav-username');
  if (!loginLink && !userMenu) return;
  if (Auth.isLoggedIn()) {
    if (loginLink) loginLink.style.display = 'none';
    if (userMenu)  { userMenu.style.display = 'flex'; }
    if (userName)  userName.textContent = Auth.user?.name || 'Account';
  } else {
    if (loginLink) loginLink.style.display = '';
    if (userMenu)  userMenu.style.display = 'none';
  }
}

// ---- LOGOUT ----
async function logout() {
  await apiCall('logout', 'POST');
  Auth.clear();
  showToast('Logged out successfully', 'info');
  setTimeout(() => location.href = 'index.html', 800);
}

// ---- STAR RATING WIDGET ----
function initStarRating(containerId, inputId) {
  const container = document.getElementById(containerId);
  const input     = document.getElementById(inputId);
  if (!container || !input) return;
  let current = 0;
  container.innerHTML = '';
  for (let i = 1; i <= 5; i++) {
    const star = document.createElement('span');
    star.textContent = '★';
    star.style.cssText = 'cursor:pointer; font-size:2rem; color:#ddd; transition:color 0.15s;';
    star.dataset.val = i;
    star.addEventListener('mouseenter', () => highlightStars(container, i));
    star.addEventListener('mouseleave', () => highlightStars(container, current));
    star.addEventListener('click', () => { current = i; input.value = i; highlightStars(container, i); });
    container.appendChild(star);
  }
}
function highlightStars(container, val) {
  container.querySelectorAll('span').forEach((s, idx) => {
    s.style.color = idx < val ? '#D4AF37' : '#ddd';
  });
}

// ---- GENERATE RECEIPT PDF (A5) ----
async function generateReceiptPDF(order) {
  // Use jsPDF from CDN (loaded in pages that need it)
  if (typeof window.jspdf === 'undefined') {
    showToast('PDF library loading, please wait...', 'info');
    return;
  }
  const { jsPDF } = window.jspdf;
  // A5 = 148 x 210 mm
  const doc = new jsPDF({ format: 'a5', unit: 'mm', orientation: 'portrait' });
  const W = 148, margin = 10, col2 = W - margin;

  // Background header
  doc.setFillColor(92, 0, 0);
  doc.rect(0, 0, W, 42, 'F');

  // Logo text
  doc.setTextColor(212, 175, 55);
  doc.setFontSize(20);
  doc.setFont('helvetica', 'bold');
  doc.text('SPICE BLAZE', W / 2, 16, { align: 'center' });

  doc.setTextColor(255, 240, 200);
  doc.setFontSize(8);
  doc.setFont('helvetica', 'normal');
  doc.text('HOT & SPICE MAASSI | Cassava Crisps', W / 2, 23, { align: 'center' });
  doc.text('Tel: +94 77 123 4567 | spiceblaze@email.com', W / 2, 29, { align: 'center' });

  doc.setFillColor(212, 175, 55);
  doc.rect(0, 34, W, 2, 'F');

  doc.setTextColor(255, 255, 255);
  doc.setFontSize(11);
  doc.setFont('helvetica', 'bold');
  doc.text('ORDER RECEIPT', W / 2, 40, { align: 'center' });

  // Order Info box
  let y = 50;
  doc.setDrawColor(220, 200, 180);
  doc.setLineWidth(0.3);
  doc.roundedRect(margin, y, W - margin * 2, 34, 2, 2, 'S');

  doc.setTextColor(92, 0, 0);
  doc.setFontSize(8);
  doc.setFont('helvetica', 'bold');
  doc.text('ORDER DETAILS', margin + 4, y + 7);

  doc.setTextColor(50, 50, 50);
  doc.setFont('helvetica', 'normal');
  doc.setFontSize(8);
  const info = [
    ['Order ID:', order.order_id],
    ['Date:', new Date(order.created_at).toLocaleDateString('en-GB', {day:'2-digit', month:'short', year:'numeric', hour:'2-digit', minute:'2-digit'})],
    ['Customer:', order.customer_name],
    ['Phone:', order.customer_phone],
    ['Status:', order.status?.toUpperCase()]
  ];
  info.forEach(([label, val], i) => {
    const row = y + 13 + (i * 5.5);
    doc.setFont('helvetica', 'bold');
    doc.text(label, margin + 4, row);
    doc.setFont('helvetica', 'normal');
    doc.text(String(val || ''), margin + 30, row);
  });

  // Items table
  y = 90;
  doc.setFillColor(92, 0, 0);
  doc.rect(margin, y, W - margin * 2, 7, 'F');
  doc.setTextColor(255, 255, 255);
  doc.setFontSize(7.5);
  doc.setFont('helvetica', 'bold');
  doc.text('PRODUCT', margin + 3, y + 4.8);
  doc.text('QTY', margin + 72, y + 4.8);
  doc.text('PRICE', margin + 85, y + 4.8);
  doc.text('TOTAL', margin + 106, y + 4.8);

  y += 8;
  doc.setTextColor(40, 40, 40);
  doc.setFont('helvetica', 'normal');
  (order.items || []).forEach((item, i) => {
    if (i % 2 === 0) { doc.setFillColor(252, 246, 240); doc.rect(margin, y - 2, W - margin * 2, 7, 'F'); }
    doc.setFontSize(7.5);
    const name = item.product_name.length > 28 ? item.product_name.substring(0, 26) + '..' : item.product_name;
    doc.text(name, margin + 3, y + 3.5);
    doc.text(String(item.quantity), margin + 73, y + 3.5);
    doc.text('LKR ' + parseFloat(item.unit_price).toFixed(2), margin + 82, y + 3.5);
    doc.text('LKR ' + parseFloat(item.line_total).toFixed(2), margin + 103, y + 3.5);
    y += 7;
  });

  // Divider
  doc.setDrawColor(212, 175, 55);
  doc.setLineWidth(0.5);
  doc.line(margin, y + 1, col2, y + 1);
  y += 6;

  // Totals
  doc.setFontSize(8);
  const totals = [
    ['Subtotal:', 'LKR ' + parseFloat(order.subtotal).toFixed(2)],
    ['Delivery Fee:', 'LKR ' + parseFloat(order.delivery_fee).toFixed(2)],
  ];
  totals.forEach(([l, v]) => {
    doc.setFont('helvetica', 'normal');
    doc.setTextColor(80, 80, 80);
    doc.text(l, col2 - 50, y);
    doc.text(v, col2 - 3, y, { align: 'right' });
    y += 6;
  });
  // Grand Total
  doc.setFillColor(92, 0, 0);
  doc.roundedRect(col2 - 60, y - 4, 58, 9, 1.5, 1.5, 'F');
  doc.setTextColor(212, 175, 55);
  doc.setFont('helvetica', 'bold');
  doc.setFontSize(9);
  doc.text('TOTAL:', col2 - 50, y + 2);
  doc.text('LKR ' + parseFloat(order.total).toFixed(2), col2 - 3, y + 2, { align: 'right' });

  y += 16;
  // Thank you
  doc.setFillColor(255, 248, 240);
  doc.roundedRect(margin, y, W - margin * 2, 16, 2, 2, 'F');
  doc.setTextColor(92, 0, 0);
  doc.setFontSize(9);
  doc.setFont('helvetica', 'bold');
  doc.text('🌶️ Thank you for your order!', W / 2, y + 7, { align: 'center' });
  doc.setFont('helvetica', 'normal');
  doc.setFontSize(7.5);
  doc.setTextColor(100, 60, 60);
  doc.text('Visit us: www.spiceblaze.lk | Enjoy every crisp!', W / 2, y + 13, { align: 'center' });

  doc.save(`SpiceBlaze_Order_${order.order_id}.pdf`);
  showToast('Receipt downloaded!', 'success');
}

// ---- CART (localStorage) ----
const Cart = {
  key: 'sb_cart',
  get()     { const c = localStorage.getItem(this.key); return c ? JSON.parse(c) : []; },
  save(c)   { localStorage.setItem(this.key, JSON.stringify(c)); },
  add(product, qty = 1) {
    const c = this.get();
    const ex = c.find(i => i.product_id === product.id);
    if (ex) ex.quantity += qty;
    else c.push({ product_id: product.id, product_name: product.name, unit_price: product.price, quantity: qty, weight: product.weight });
    this.save(c);
    this.updateBadge();
  },
  remove(productId) {
    const c = this.get().filter(i => i.product_id !== productId);
    this.save(c);
    this.updateBadge();
  },
  update(productId, qty) {
    const c = this.get();
    const item = c.find(i => i.product_id === productId);
    if (item) { if (qty <= 0) this.remove(productId); else { item.quantity = qty; this.save(c); } }
    this.updateBadge();
  },
  clear()   { localStorage.removeItem(this.key); this.updateBadge(); },
  total()   { return this.get().reduce((s, i) => s + i.unit_price * i.quantity, 0); },
  count()   { return this.get().reduce((s, i) => s + i.quantity, 0); },
  updateBadge() {
    const badge = document.getElementById('cart-count');
    if (badge) { const c = this.count(); badge.textContent = c; badge.style.display = c > 0 ? 'inline-flex' : 'none'; }
  }
};

// ---- ON DOM READY ----
document.addEventListener('DOMContentLoaded', () => {
  setActiveNav();
  initHamburger();
  updateNavAuth();
  Cart.updateBadge();
});
