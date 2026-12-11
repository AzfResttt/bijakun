/* ==========================================================
   Bijakun - app.js
   Satu file untuk semua interaksi. Setiap halaman punya fungsi
   sendiri di objek `pages`, dipilih lewat <body data-page="...">.
   Data pengguna disimpan di localStorage (awalan "bj_").
   ========================================================== */
(() => {
'use strict';

/* ---------- Helper ---------- */
const $  = (s, c = document) => c.querySelector(s);
const $$ = (s, c = document) => [...c.querySelectorAll(s)];
const BJ = window.BJ || { user: null, csrf: '', materi: {}, progress: {}, quiz: {}, plans: {} };
// Pengguna yang sedang login (dari session PHP, lihat includes/footer.php)
const ME = BJ.user || { id: 'guest', name: 'Tamu' };

// Semua data pengguna ada di database (dikirim lewat window.BJ / folder api/).
// localStorage hanya menyimpan preferensi tampilan (bahasa), dipisah per akun (bj_<id>_...).
const store = {
  get(k, d) { try { const v = localStorage.getItem(`bj_${ME.id}_${k}`); return v === null ? d : JSON.parse(v); } catch (e) { return d; } },
  set(k, v) { try { localStorage.setItem(`bj_${ME.id}_${k}`, JSON.stringify(v)); } catch (e) { /* storage penuh / diblokir */ } },
};
const esc = s => String(s).replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
const rp = n => n.toLocaleString('id-ID');
const clamp = (n, a, b) => Math.min(b, Math.max(a, n));

// Panggil API di folder api/. Selalu mengembalikan { ok, message, ... }.
// Contoh: await api('quiz.php', 'start', { materi: 1 })
async function api(endpoint, action, data = {}, opts = {}) {
  try {
    const res = await fetch('api/' + endpoint, {
      method: 'POST',
      credentials: 'same-origin',
      keepalive: !!opts.keepalive, // supaya tetap terkirim saat halaman ditutup
      headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': BJ.csrf },
      body: JSON.stringify(Object.assign({ action }, data)),
    });
    if (res.status === 401) { location.href = 'login.php'; }
    return await res.json();
  } catch (e) {
    return { ok: false, message: 'Tidak bisa terhubung ke server. Coba lagi.' };
  }
}

// YouTube IFrame API: dimuat sekali, callback dijalankan setelah siap
const ytQueue = [];
function loadYT(cb) {
  if (window.YT && YT.Player) { cb(); return; }
  ytQueue.push(cb);
  if (ytQueue.length > 1) return; // script sedang dimuat
  const prev = window.onYouTubeIframeAPIReady;
  window.onYouTubeIframeAPIReady = () => { if (prev) prev(); ytQueue.splice(0).forEach(f => f()); };
  const s = document.createElement('script'); s.src = 'https://www.youtube.com/iframe_api'; document.head.appendChild(s);
}
const YT_RE = /(?:youtu\.be\/|youtube\.com\/(?:watch\?(?:.*&)?v=|embed\/|shorts\/|live\/))([A-Za-z0-9_-]{11})/;
// Durasi video YouTube (detik) lewat pemutar tersembunyi; 0 kalau tidak terbaca (mis. siaran yang belum mulai)
const ytDurationOf = vid => new Promise(res => loadYT(() => {
  const box = document.createElement('div'), inner = document.createElement('div');
  box.style.cssText = 'position:fixed;left:-9999px;top:0;width:1px;height:1px;overflow:hidden';
  box.appendChild(inner); document.body.appendChild(box);
  const done = d => { box.remove(); res(Math.round(d) || 0); };
  const t = setTimeout(() => done(0), 8000);
  const p = new YT.Player(inner, { videoId: vid, width: 1, height: 1,
    events: { onReady: () => { clearTimeout(t); done(p.getDuration()); }, onError: () => { clearTimeout(t); done(0); } } });
}));
// Durasi file video lokal (detik) sebelum di-upload
const fileDurationOf = file => new Promise(res => {
  const v = document.createElement('video'); v.preload = 'metadata';
  const done = d => { URL.revokeObjectURL(v.src); res(isFinite(d) ? Math.round(d) : 0); };
  v.onloadedmetadata = () => {
    if (isFinite(v.duration)) { done(v.duration); return; }
    v.ontimeupdate = () => { v.ontimeupdate = null; done(v.duration); }; // WebM tanpa durasi
    v.currentTime = 1e101;
  };
  v.onerror = () => res(0);
  setTimeout(() => res(0), 15000);
  v.src = URL.createObjectURL(file);
});

let toastTimer;
function toast(msg) {
  const t = $('#toast'); if (!t) return;
  t.textContent = msg; t.classList.add('show');
  clearTimeout(toastTimer); toastTimer = setTimeout(() => t.classList.remove('show'), 2600);
}

function openModal(html) {
  const bg = document.createElement('div');
  bg.className = 'modal-bg';
  bg.innerHTML = `<div class="modal" role="dialog" aria-modal="true">${html}</div>`;
  document.body.appendChild(bg);
  const close = () => { bg.remove(); document.removeEventListener('keydown', onKey); };
  const onKey = e => { if (e.key === 'Escape') close(); };
  document.addEventListener('keydown', onKey);
  bg.addEventListener('click', e => { if (e.target === bg || e.target.closest('[data-close]')) close(); });
  const first = $('input,button', bg); first && first.focus();
  return { el: bg, close };
}

/* ---------- Progres belajar (dari database) ---------- */
const getProg = () => BJ.progress;
function syncProgress() {
  const p = getProg();
  $$('[data-prog]').forEach(el => {
    const [id, k] = el.dataset.prog.split(':');
    const v = (p[id] && p[id][k]) || 0;
    const f = $('.fill', el), l = $('.pct', el);
    if (l) l.textContent = v + '%';
    if (f) requestAnimationFrame(() => { f.style.width = v + '%'; });
  });
}
const statusOf = s => s >= 85 ? ['Sangat Baik', '#4fd1a5'] : s >= 70 ? ['Baik', '#4fd1a5'] : ['Perlu Belajar Lagi', '#ff6b7a'];

/* ---------- i18n sederhana ---------- */
const I18N = {
  id: { welcome: 'Selamat datang kembali,', featured: 'Fitur Pilihan', performance: 'Grafik Performa', practice: 'Latihan Soal', leaderboard: 'Peringkat', todo: 'Daftar Tugas', daily: 'Target Harian', calendar: 'Kalender', password: 'Ganti Password', language: 'Bahasa', subscription: 'Langganan Saya', help: 'Bantuan', logout: 'Keluar' },
  en: { welcome: 'Welcome back,', featured: 'Featured Plans', performance: 'Performance Chart', practice: 'Practice Questions', leaderboard: 'Leaderboard', todo: 'To Do List', daily: 'Daily Targets', calendar: 'Calendar', password: 'Change Password', language: 'Language', subscription: 'My Subscription', help: 'Help', logout: 'Log Out' },
};
function applyLang() {
  const lang = store.get('lang', 'id');
  document.documentElement.lang = lang;
  $$('[data-i18n]').forEach(el => { const t = I18N[lang][el.dataset.i18n]; if (t) el.textContent = t; });
}

// "5 menit lalu", "Kemarin", dst.
function ago(ts) {
  const s = Math.max(0, (Date.now() - ts) / 1000);
  if (s < 60) return 'Baru saja';
  if (s < 3600) return Math.floor(s / 60) + ' menit lalu';
  if (s < 86400) return Math.floor(s / 3600) + ' jam lalu';
  if (s < 172800) return 'Kemarin';
  return new Date(ts).toLocaleDateString('id-ID', { day: 'numeric', month: 'short' });
}

/* ---------- Header: notifikasi (dari database) ---------- */
function initHeader() {
  applyLang();

  const bell = $('#bellBtn'); if (!bell) return;
  const panel = $('#notifPanel'), list = $('#notifList'), badge = $('#bellBadge');
  const notes = BJ.notifications || [];
  const draw = () => {
    list.innerHTML = notes.length ? notes.map((n, i) => `<li class="${n.read ? 'read' : 'new'}${n.link ? ' has-link' : ''}" data-i="${i}"><i></i><div>${esc(n.t)}<time>${ago(n.ts)}</time></div></li>`).join('') : '<li>Belum ada notifikasi.</li>';
    badge.hidden = !notes.some(n => !n.read);
  };
  draw();
  const toggle = show => { panel.hidden = !show; bell.setAttribute('aria-expanded', show); };
  bell.addEventListener('click', e => { e.stopPropagation(); toggle(panel.hidden); });
  document.addEventListener('click', e => { if (!panel.contains(e.target)) toggle(false); });
  document.addEventListener('keydown', e => { if (e.key === 'Escape') toggle(false); });
  list.addEventListener('click', async e => {
    const li = e.target.closest('li[data-i]'); if (!li) return;
    const n = notes[li.dataset.i];
    if (!n.read) { n.read = true; draw(); await api('notifications.php', 'read', { id: n.id }); }
    if (n.link) location.href = n.link;
  });
  $('#notifRead').addEventListener('click', () => { notes.forEach(n => n.read = true); draw(); api('notifications.php', 'read_all'); });
  initSearch();
}

/* ---------- Pencarian global: tombol cari di bilah atas atau tekan "/" ---------- */
function initSearch() {
  const btn = $('#searchBtn'); if (!btn) return;
  const MON = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
  const S = BJ.search || { exams: [], live: [] };
  const fmtDate = d => `${+d.slice(8)} ${MON[+d.slice(5, 7) - 1]} ${d.slice(0, 4)}`;
  // Satu daftar datar: [jenis, judul, keterangan, link]
  const index = [
    ...(BJ.order || []).flatMap(id => {
      const m = BJ.materi[id];
      return [['Video', m.name, 'Materi & video · ' + m.teacher, `video.php?m=${id}`], ['Latihan', m.name, 'Latihan soal', `latihan.php?m=${id}`]];
    }),
    ...S.exams.map(x => ['Ujian', x.name, x.desc, `latihan.php?m=${x.id}`]),
    ...S.live.map(l => ['Live', l.topic, `${l.who} · ${fmtDate(l.date)}, ${l.time} WIB`, `live.php?d=${l.date}`]),
    ...[['Beranda', 'index.php'], ['Belajar', 'belajar.php'], ['Komunitas', 'komunitas.php'], ['Chat grup', 'chat.php'],
        ['Statistik & peringkat', 'statistik.php'], ['Daftar tugas & kalender live', 'todo.php'], ['Paket saya', 'paket.php'],
        ['Langganan Premium', 'langganan.php'], ['Sertifikat', 'sertifikat.php'], ['Pengaturan', 'pengaturan.php']]
      .map(([t, h]) => ['Halaman', t, '', h]),
  ];
  const norm = s => s.toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, '');
  const keys = index.map(r => norm(r[1] + ' ' + r[2] + ' ' + r[0]));

  const open = () => {
    const m = openModal(`<div class="gsearch"><label class="search"><input type="search" id="gsInput" placeholder="Cari materi, latihan, live, halaman…" aria-label="Cari" autocomplete="off">${btn.innerHTML}</label>
      <ul class="gs-list" id="gsList" role="listbox"></ul><p class="muted gs-hint">↑ ↓ untuk memilih · Enter untuk membuka · Esc untuk menutup</p></div>`);
    m.el.classList.add('gs-bg');
    const inp = $('#gsInput', m.el), list = $('#gsList', m.el);
    let hits = [], cur = 0;
    const draw = () => {
      const words = norm(inp.value.trim()).split(/\s+/).filter(Boolean);
      hits = words.length ? index.filter((r, i) => words.every(w => keys[i].includes(w))).slice(0, 20) : index.filter(r => r[0] === 'Live').slice(-5).concat(index.filter(r => r[0] === 'Halaman').slice(0, 5));
      cur = 0;
      list.innerHTML = hits.length
        ? hits.map((r, i) => `<li role="option"${i === cur ? ' aria-selected="true"' : ''}><a href="${esc(r[3])}"><span class="gs-type t-${esc(r[0].toLowerCase())}">${esc(r[0])}</span><span><b>${esc(r[1])}</b>${r[2] ? `<small>${esc(r[2])}</small>` : ''}</span></a></li>`).join('')
        : '<li class="empty">Tidak ada hasil. Coba kata kunci lain.</li>';
    };
    const move = d => {
      if (!hits.length) return;
      cur = (cur + d + hits.length) % hits.length;
      $$('li[role=option]', list).forEach((li, i) => li.setAttribute('aria-selected', i === cur));
      $$('li[role=option]', list)[cur].scrollIntoView({ block: 'nearest' });
    };
    inp.addEventListener('input', draw);
    inp.addEventListener('keydown', e => {
      if (e.key === 'ArrowDown') { e.preventDefault(); move(1); }
      else if (e.key === 'ArrowUp') { e.preventDefault(); move(-1); }
      else if (e.key === 'Enter' && hits[cur]) { e.preventDefault(); location.href = hits[cur][3]; }
    });
    draw(); inp.focus();
  };
  btn.addEventListener('click', open);
  document.addEventListener('keydown', e => {
    if (e.key === '/' && !e.ctrlKey && !e.metaKey && !/^(INPUT|TEXTAREA|SELECT)$/.test(document.activeElement.tagName) && !$('.modal-bg')) {
      e.preventDefault(); open();
    }
  });
}

/* ==========================================================
   HALAMAN
   ========================================================== */
const pages = {};

/* ---------- Dashboard ---------- */
pages.dashboard = () => {
  syncProgress();
  // Rata-rata progres semua materi per hari/minggu, dari progress_log (lihat chart_data() di learning.php)
  const DATA = BJ.chart;
  const sel = $('#range'), box = $('#chart');
  const draw = () => areaChart(box, DATA[sel.value]);
  sel.addEventListener('change', draw);
  draw();
  // Gambar ulang saat lebar kartu melewati batas ringkas, supaya label tetap terbaca di HP
  let compact = box.clientWidth < 520;
  new ResizeObserver(() => { const c = box.clientWidth < 520; if (c !== compact) { compact = c; draw(); } }).observe(box);
};

const SHORT_LABEL = { 'Hari ini': 'Kini', '3 mgg lalu': '3 mgg', '2 mgg lalu': '2 mgg', 'Minggu lalu': 'Lalu', 'Minggu ini': 'Kini' };
function areaChart(box, d) {
  // Di layar sempit viewBox dikecilkan supaya teks sumbu tidak ikut menciut jadi tak terbaca
  const compact = box.clientWidth < 520;
  const W = compact ? 360 : 720, H = compact ? 220 : 300, L = compact ? 38 : 44, R = compact ? 14 : 20, T = 12, B = 30, iw = W - L - R, ih = H - T - B, n = d.labels.length;
  const label = l => compact ? (SHORT_LABEL[l] || l.slice(0, 3)) : l;
  const x = i => L + iw * i / (n - 1), y = v => T + ih * (1 - v / 100);
  const series = [{ name: 'Latihan Soal', color: '#fae9a4', line: '#f0c93c', data: d.latihan }, { name: 'Teori', color: '#d3e4fa', line: '#8fb5ea', data: d.teori }];
  let s = `<svg viewBox="0 0 ${W} ${H}" role="img" aria-label="Grafik performa teori dan latihan soal">`;
  for (let g = 0; g <= 100; g += 20) s += `<line class="grid" x1="${L}" x2="${W - R}" y1="${y(g)}" y2="${y(g)}"/><text class="tick" x="${L - 8}" y="${y(g) + 4}" text-anchor="end">${g}%</text>`;
  d.labels.forEach((l, i) => { s += `<text class="tick" x="${x(i)}" y="${H - 8}" text-anchor="middle">${label(l)}</text>`; });
  series.forEach(se => {
    const pts = se.data.map((v, i) => `${x(i)},${y(v)}`).join('L');
    s += `<path class="area" fill="${se.color}" d="M${pts}L${x(n - 1)},${y(0)}L${x(0)},${y(0)}Z"/>`;
  });
  s += `<line class="cursor" x1="0" x2="0" y1="${T}" y2="${T + ih}" style="opacity:0"/><circle class="dot d1" r="5" fill="#f0c93c" style="opacity:0"/><circle class="dot d2" r="5" fill="#8fb5ea" style="opacity:0"/></svg><div class="tip-box"></div>`;
  box.innerHTML = s;
  const svg = $('svg', box), cur = $('.cursor', box), d1 = $('.d1', box), d2 = $('.d2', box), tip = $('.tip-box', box);
  const hide = () => { [cur, d1, d2].forEach(e => e.style.opacity = 0); tip.classList.remove('show'); };
  svg.addEventListener('pointermove', e => {
    const r = svg.getBoundingClientRect();
    const vx = (e.clientX - r.left) / r.width * W;
    const i = clamp(Math.round((vx - L) / iw * (n - 1)), 0, n - 1);
    cur.setAttribute('x1', x(i)); cur.setAttribute('x2', x(i)); cur.style.opacity = 1;
    d1.setAttribute('cx', x(i)); d1.setAttribute('cy', y(d.latihan[i])); d1.style.opacity = 1;
    d2.setAttribute('cx', x(i)); d2.setAttribute('cy', y(d.teori[i])); d2.style.opacity = 1;
    tip.innerHTML = `<b>${d.labels[i]}</b><br>Teori ${d.teori[i]}% · Latihan ${d.latihan[i]}%`;
    tip.style.left = (x(i) / W * r.width) + 'px'; tip.style.top = (y(d.latihan[i]) / H * r.height) + 'px';
    tip.classList.add('show');
  });
  svg.addEventListener('pointerleave', hide);
}

/* ---------- Langganan ---------- */
pages.langganan = () => {
  let months = 1;
  const tiers = $$('.tier');
  const cur = () => BJ.plan;
  const render = () => {
    const plan = cur();
    tiers.forEach(t => {
      const price = +t.dataset.price * (months === 12 ? 10 : 1);
      $('[data-amount]', t).textContent = rp(price);
      $('[data-unit]', t).textContent = months === 12 ? '/ tahun' : '/ bulan';
      const active = plan && plan.key === t.dataset.plan;
      t.classList.toggle('selected', !!active);
      $('.active-tag', t).hidden = !active;
      const b = $('[data-choose]', t);
      b.textContent = active ? 'Paket kamu' : (plan ? 'Ganti ke paket ini' : 'Pilih paket');
      b.disabled = !!active;
    });
  };
  $$('.switch button').forEach(b => b.addEventListener('click', () => {
    months = +b.dataset.period;
    $$('.switch button').forEach(x => x.classList.toggle('on', x === b));
    render();
  }));
  $$('[data-choose]').forEach(b => b.addEventListener('click', () => {
    const key = b.dataset.choose, [name, base] = BJ.plans[key], price = base * (months === 12 ? 10 : 1);
    const m = openModal(`
      <h3>Konfirmasi paket</h3>
      <p><b>${esc(name)}</b> · Rp${rp(price)} ${months === 12 ? 'per tahun' : 'per bulan'}</p>
      <div class="pay">
        ${(BJ.payMethods || []).map((v, k) => `<label><input type="radio" name="pay" value="${esc(v)}"${k ? '' : ' checked'}> ${esc(v)}</label>`).join('')}
      </div>
      <p class="muted">Simulasi: belum terhubung ke payment gateway, paket langsung aktif.</p>
      <div class="row"><button class="btn ghost" data-close type="button">Batal</button><button class="btn" id="payGo" type="button">Bayar Rp${rp(price)}</button></div>`);
    $('#payGo', m.el).addEventListener('click', async e => {
      const via = $('input[name=pay]:checked', m.el).value;
      e.target.disabled = true;
      const r = await api('subscription.php', 'subscribe', { plan: key, months, method: via });
      e.target.disabled = false;
      if (!r.ok) { toast(r.message); return; }
      BJ.plan = r.plan;
      m.close(); render(); toast(r.message);
    });
  }));
  render();
};

/* ---------- Belajar: daftar materi ---------- */
pages.belajar = () => {
  syncProgress();
  $$('[data-list]').forEach(panel => {
    const inp = $('[data-filter]', panel), items = $$('.item', panel), empty = $('.empty', panel);
    inp.addEventListener('input', () => {
      const q = inp.value.trim().toLowerCase(); let shown = 0;
      items.forEach(it => { const ok = it.dataset.name.includes(q); it.hidden = !ok; if (ok) shown++; });
      empty.hidden = shown > 0;
    });
  });
};

/* ---------- Video (file upload atau YouTube, diatur di Panel Konten) ---------- */
// Aturan progres sama untuk kedua jenis: hanya bertambah saat video diputar dari bagian
// yang sudah ditonton, tidak bisa digeser melewati titik terjauh, dan server membatasi
// kenaikannya sesuai waktu tonton sebenarnya (api/progress.php).
pages.video = () => {
  const root = $('.video-panel'); if (!root) return; // materi terkunci (panel upgrade)
  const id = root.dataset.materi, screen = $('#screen'), mode = screen.dataset.mode, after = $('#after');
  const savedPct = () => getProg()[id].t;
  if (savedPct() >= 100) after.hidden = false;
  if (mode === 'none') return;

  const fill = $('#watchFill'), pctLabel = $('#watchPct');
  const fmt = s => `${Math.floor(s / 60)}:${String(Math.floor(s % 60)).padStart(2, '0')}`;
  let dur = 0, reached = 0, last = 0, sending = false, resumed = false;

  const paint = () => { const p = Math.max(savedPct(), dur ? Math.floor(reached / dur * 100) : 0); fill.style.width = p + '%'; pctLabel.textContent = p + '%'; };
  const save = async (keepalive = false) => {
    if (!dur) return;
    const pct = reached >= dur - 1 ? 100 : Math.floor(reached / dur * 100);
    if (pct <= savedPct() || (sending && !keepalive)) return;
    sending = true;
    const r = await api('progress.php', 'video', { materi: +id, pct }, { keepalive });
    sending = false;
    if (r.ok) { BJ.progress[id].t = r.t; paint(); if (r.t >= 100) { after.hidden = false; toast('Video selesai. Progres tersimpan.'); } }
  };
  // Dipanggil berkala saat video berjalan: t = posisi sekarang (detik)
  const onTime = (t, playing) => {
    if (playing && t >= last && t - last < 3 && last <= reached + 1) reached = Math.max(reached, t); // ditonton berurutan
    last = t; paint();
    if (playing) save();
  };
  const ready = d => {
    dur = d; reached = savedPct() / 100 * dur; last = reached; paint();
    return reached > 2 && reached < dur - 2 ? reached : 0; // posisi lanjut menonton
  };
  window.addEventListener('pagehide', () => save(true));

  if (mode === 'file') {
    const v = $('#vid');
    v.addEventListener('loadedmetadata', () => {
      // Durasi dari file; kalau tidak terbaca (sebagian WebM), pakai durasi yang disimpan admin
      const resume = ready(isFinite(v.duration) && v.duration > 0 ? v.duration : BJ.materi[id].dur);
      if (resume && !resumed) { v.currentTime = resume; resumed = true; toast('Melanjutkan dari ' + fmt(resume)); }
    });
    v.addEventListener('timeupdate', () => onTime(v.currentTime, !v.paused));
    v.addEventListener('seeking', () => {
      if (dur && v.currentTime > reached + 1.5) { v.currentTime = reached; toast('Tonton dulu bagian sebelumnya, ya'); }
      last = v.currentTime;
    });
    v.addEventListener('ended', () => { if (last >= reached - 2) reached = dur; save(); });
    v.addEventListener('pause', () => save());
    return;
  }

  // YouTube: IFrame API, posisi dibaca tiap 1 detik
  const yt = screen.dataset.yt;
  const start = () => {
    let timer;
    const player = new YT.Player('ytPlayer', {
      videoId: yt, width: '100%', height: '100%',
      playerVars: { rel: 0, modestbranding: 1, playsinline: 1 },
      events: {
        onReady: () => {
          const resume = ready(player.getDuration());
          if (resume) { player.seekTo(resume, true); player.pauseVideo(); toast('Melanjutkan dari ' + fmt(resume)); }
        },
        onStateChange: e => {
          clearInterval(timer);
          if (e.data === YT.PlayerState.PLAYING) {
            if (!dur) ready(player.getDuration());
            timer = setInterval(() => {
              const t = player.getCurrentTime();
              if (dur && t > reached + 3) { player.seekTo(reached, true); toast('Tonton dulu bagian sebelumnya, ya'); last = reached; return; }
              onTime(t, true);
            }, 1000);
          } else if (e.data === YT.PlayerState.ENDED) { reached = dur; save(); }
          else save();
        },
      },
    });
  };
  if (window.YT && YT.Player) start();
  else {
    window.onYouTubeIframeAPIReady = start;
    const s = document.createElement('script'); s.src = 'https://www.youtube.com/iframe_api'; document.head.appendChild(s);
  }
};

/* ---------- Latihan soal ---------- */
pages.latihan = () => {
  const root = $('#quiz'); if (!root) return; // latihan terkunci (panel upgrade)
  const id = root.dataset.materi, qs = (BJ.quiz && BJ.quiz[id]) || [];
  const body = $('#quizBody'), result = $('#result');
  if (!qs.length) {
    body.hidden = true; $('.quiz-top', root).hidden = true;
    result.hidden = false;
    result.innerHTML = `<div class="empty-quiz"><h2 class="h" style="justify-content:center">Soal segera hadir</h2><p>Latihan untuk materi ini belum tersedia. Tonton videonya dulu, ya.</p><div class="row"><a class="btn ghost" href="belajar.php">Kembali ke daftar</a><a class="btn" href="video.php?m=${id}">Tonton video</a></div></div>`;
    return;
  }
  // Kunci jawaban tidak ada di browser: tiap jawaban diperiksa lewat api/quiz.php.
  let i = 0, picked = null, checked = false, busy = false; const res = [];
  const L = ['A', 'B', 'C', 'D'];
  const dots = $('#dots'), opts = $('#options'), fb = $('#feedback'), chk = $('#checkBtn'), nxt = $('#nextBtn');
  const start = async () => {
    const r = await api('quiz.php', 'start', { materi: +id });
    if (!r.ok) { toast(r.message); return false; }
    res.length = 0; i = 0; result.hidden = true; body.hidden = false; show();
    return true;
  };
  const failed = r => {
    toast(r.message);
    if (r.restart) start();
  };

  const drawDots = () => { dots.innerHTML = qs.map((_, k) => `<i class="${k < res.length ? (res[k] ? 'ok' : 'no') : k === i ? 'now' : ''}"></i>`).join(''); };
  const show = () => {
    const q = qs[i]; picked = null; checked = false;
    $('#qNum').textContent = (i + 1) + '.';
    $('#qText').textContent = q.q;
    opts.innerHTML = q.o.map((t, k) => `<button type="button" class="opt" role="radio" aria-checked="false" data-k="${k}">${L[k]}. ${esc(t)}</button>`).join('');
    fb.hidden = true; chk.hidden = false; chk.disabled = true; nxt.hidden = true; drawDots();
  };
  const pick = k => {
    if (checked || busy) return; picked = k;
    $$('.opt', opts).forEach((b, j) => { b.classList.toggle('sel', j === k); b.setAttribute('aria-checked', j === k); });
    chk.disabled = false;
  };
  const check = async () => {
    if (picked === null || checked || busy) return;
    busy = true; chk.disabled = true;
    const r = await api('quiz.php', 'answer', { materi: +id, index: i, choice: picked });
    busy = false;
    if (!r.ok) { chk.disabled = false; failed(r); return; }
    checked = true; res.push(r.correct);
    $$('.opt', opts).forEach((b, j) => { b.disabled = true; b.classList.remove('sel'); if (j === r.answer) b.classList.add('right'); else if (j === picked) b.classList.add('wrong'); });
    fb.className = 'feedback ' + (r.correct ? 'ok' : 'no'); fb.hidden = false;
    // Pembahasan hanya dikirim server untuk paket PRO ke atas
    const why = r.explanation !== null ? esc(r.explanation)
      : `Jawaban yang benar: <b>${L[r.answer]}</b>. <a class="link-alt" href="langganan.php">Buka pembahasan lengkap dengan Premium PRO</a>`;
    fb.innerHTML = `<b>${r.correct ? 'Benar!' : 'Belum tepat.'}</b> ${why}`;
    chk.hidden = true; nxt.hidden = false; nxt.textContent = i === qs.length - 1 ? 'Lihat hasil' : 'Soal berikutnya'; nxt.focus(); drawDots();
  };
  const finish = async () => {
    if (busy) return;
    if (res.length < qs.length) { toast('Periksa jawaban soal ini dulu, ya'); return; }
    busy = true; nxt.disabled = true;
    const r = await api('quiz.php', 'finish', { materi: +id });
    busy = false; nxt.disabled = false;
    if (!r.ok) { failed(r); return; }
    BJ.progress[id].l = r.best; BJ.stats = r.stats;
    body.hidden = true; result.hidden = false;
    const order = BJ.order || [], pos = order.indexOf(+id), nextId = pos > -1 ? order[pos + 1] : null;
    const [st] = statusOf(r.score), hasNext = nextId && BJ.materi[nextId];
    const xpText = r.xp > 0 ? `Kamu dapat +${r.xp} XP.` : 'Belum ada XP tambahan. XP hanya diberikan saat kamu memecahkan skor terbaikmu di materi ini.';
    result.innerHTML = `<div class="score">${r.score}</div><p><b>${r.right} dari ${r.total} benar</b> · ${st}. ${xpText}</p>
      <div class="row"><button class="btn ghost" id="again" type="button">Ulangi soal</button><a class="btn ghost" href="belajar.php">Daftar materi</a>${hasNext ? `<a class="btn" href="latihan.php?m=${nextId}">Materi berikutnya</a>` : ''}</div>`;
    $('#again').addEventListener('click', start);
  };
  opts.addEventListener('click', e => { const b = e.target.closest('.opt'); if (b) pick(+b.dataset.k); });
  chk.addEventListener('click', check);
  // Lanjut hanya setelah jawaban soal ini diperiksa server
  nxt.addEventListener('click', () => {
    if (!checked) { toast('Pilih jawaban lalu klik "Periksa jawaban" dulu'); return; }
    if (i === qs.length - 1) finish(); else { i++; show(); }
  });
  document.addEventListener('keydown', e => {
    if (e.target.matches('input,textarea') || body.hidden) return;
    const k = 'abcd'.indexOf(e.key.toLowerCase());
    if (k > -1 && k < 4 && !checked) pick(k);
    if (e.key === 'Enter' && !e.target.closest('button,a')) { checked ? nxt.click() : check(); }
  });
  body.hidden = true;
  start();
};

/* ---------- Panel Admin Konten: daftar materi ---------- */
pages['admin-konten'] = () => {
  document.addEventListener('click', async e => {
    const li = e.target.closest('.admin-list li'), b = e.target.closest('button');
    if (!li || !b) return;
    const id = +li.dataset.id;
    if (b.dataset.move) {
      b.disabled = true;
      await api('content.php', 'materi_move', { id, dir: +b.dataset.move });
      location.reload();
    } else if (b.hasAttribute('data-del')) {
      const name = $('.admin-main b', li).textContent;
      if (!(await confirmDialog('Hapus materi?', `"${name}" beserta videonya dan semua soalnya akan dihapus permanen.`, 'Hapus'))) return;
      const r = await api('content.php', 'materi_delete', { id });
      toast(r.message); if (r.ok) setTimeout(() => location.reload(), 500);
    }
  });
};

/* ---------- Panel Admin Konten: edit materi, video, soal ---------- */
pages['admin-materi'] = () => {
  const A = BJ.admin, mid = A.materi;
  const msg = (el, text, ok) => { el.textContent = text; el.className = 'form-msg' + (ok ? ' ok' : ''); };

  // Detail materi
  $('#materiForm').addEventListener('submit', async e => {
    e.preventDefault();
    const f = e.target, btn = $('button[type=submit]', f);
    btn.disabled = true;
    const r = await api('content.php', 'materi_save', {
      id: mid, name: f.name.value, teacher: f.teacher.value, description: f.description.value,
      is_free: f.is_free.checked, published: f.published.checked,
    });
    btn.disabled = false;
    if (!r.ok) { msg($('#materiMsg'), r.message); return; }
    if (!mid) { location.href = 'admin-materi.php?id=' + r.id; return; } // materi baru: lanjut isi video & soal
    msg($('#materiMsg'), r.message, true); toast(r.message);
  });
  if (!mid) return;

  // Video: tab upload / YouTube
  const vmsg = $('#videoMsg');
  $$('[data-vtab]').forEach(b => b.addEventListener('click', () => {
    $$('[data-vtab]').forEach(x => x.classList.toggle('on', x === b));
    $$('[data-vpane]').forEach(p => { p.hidden = p.dataset.vpane !== b.dataset.vtab; });
  }));
  const rm = $('#videoRemove');
  rm && rm.addEventListener('click', async () => {
    if (!(await confirmDialog('Hapus video?', 'Video dilepas dari materi ini. File upload ikut dihapus dari server.', 'Hapus'))) return;
    const r = await api('content.php', 'video_remove', { id: mid });
    toast(r.message); if (r.ok) setTimeout(() => location.reload(), 500);
  });

  // Upload per potongan (Cloudflare membatasi 100 MB per request)
  const prog = $('#uploadProg'), ufill = $('#uploadFill'), utext = $('#uploadText');
  let cancelled = false, current = null;
  const durationOf = file => new Promise(res => {
    const v = document.createElement('video'); v.preload = 'metadata';
    const done = d => { URL.revokeObjectURL(v.src); res(isFinite(d) ? Math.round(d) : 0); };
    v.onloadedmetadata = () => {
      if (isFinite(v.duration)) { done(v.duration); return; }
      // WebM hasil rekaman sering tanpa durasi: lompat ke ujung supaya browser menghitungnya
      v.ontimeupdate = () => { v.ontimeupdate = null; done(v.duration); };
      v.currentTime = 1e101;
    };
    v.onerror = () => res(0);
    setTimeout(() => res(0), 15000);
    v.src = URL.createObjectURL(file);
  });
  const sendChunk = (upload, offset, blob) => fetch(`api/upload.php?action=chunk&upload=${upload}&offset=${offset}`, {
    method: 'POST', credentials: 'same-origin',
    headers: { 'Content-Type': 'application/octet-stream', 'X-CSRF-Token': BJ.csrf }, body: blob,
  }).then(r => r.json()).catch(() => ({ ok: false, message: 'Koneksi terputus.' }));

  $('#videoFile').addEventListener('change', async e => {
    const file = e.target.files[0]; e.target.value = '';
    if (!file) return;
    if (!/\.(mp4|webm)$/i.test(file.name)) { msg(vmsg, 'Format video harus MP4 atau WebM.'); return; }
    if (file.size > A.maxMb * 1048576) { msg(vmsg, `Ukuran video maksimal ${A.maxMb} MB.`); return; }
    msg(vmsg, 'Membaca durasi video…', true);
    const duration = await durationOf(file);
    const s = await api('upload.php', 'start', { materi: mid, size: file.size, name: file.name });
    if (!s.ok) { msg(vmsg, s.message); return; }
    current = s.upload; cancelled = false; prog.hidden = false; msg(vmsg, '');
    const label = $('#videoFile').nextElementSibling; label.textContent = file.name;
    let offset = 0;
    while (offset < file.size) {
      if (cancelled) return;
      const blob = file.slice(offset, offset + s.chunk);
      let r, tries = 0;
      do { r = await sendChunk(current, offset, blob); } while (!r.ok && ++tries < 3 && !cancelled);
      if (!r.ok) { msg(vmsg, 'Upload gagal: ' + r.message); prog.hidden = true; await api('upload.php', 'cancel', { upload: current }); return; }
      offset = r.got;
      const p = Math.floor(offset / file.size * 100);
      ufill.style.width = p + '%'; utext.textContent = `${p}% · ${(offset / 1048576).toFixed(1)} / ${(file.size / 1048576).toFixed(1)} MB`;
    }
    utext.textContent = 'Menyimpan…';
    const f = await api('upload.php', 'finish', { upload: current, duration });
    current = null;
    if (!f.ok) { msg(vmsg, f.message); prog.hidden = true; return; }
    toast(f.message); setTimeout(() => location.reload(), 600);
  });
  $('#uploadCancel').addEventListener('click', async () => {
    cancelled = true; prog.hidden = true; $('#videoFile').nextElementSibling.textContent = 'Pilih file video…';
    if (current) { await api('upload.php', 'cancel', { upload: current }); current = null; }
    msg(vmsg, 'Upload dibatalkan.');
  });

  // PDF materi: upload per potongan lewat api/upload.php (kind: pdf)
  const pmsg = $('#pdfMsg'), pprog = $('#pdfProg');
  const prm = $('#pdfRemove');
  prm && prm.addEventListener('click', async () => {
    if (!(await confirmDialog('Hapus PDF?', 'PDF dilepas dari materi ini dan filenya dihapus dari server.', 'Hapus'))) return;
    const r = await api('content.php', 'pdf_remove', { id: mid });
    toast(r.message); if (r.ok) setTimeout(() => location.reload(), 500);
  });
  $('#pdfFile') && $('#pdfFile').addEventListener('change', async e => {
    const file = e.target.files[0]; e.target.value = '';
    if (!file) return;
    if (!/\.pdf$/i.test(file.name)) { msg(pmsg, 'File materi harus berformat PDF.'); return; }
    if (file.size > A.pdfMaxMb * 1048576) { msg(pmsg, `Ukuran PDF maksimal ${A.pdfMaxMb} MB.`); return; }
    const s = await api('upload.php', 'start', { materi: mid, size: file.size, name: file.name, kind: 'pdf' });
    if (!s.ok) { msg(pmsg, s.message); return; }
    e.target.nextElementSibling.textContent = file.name; pprog.hidden = false; msg(pmsg, '');
    let offset = 0;
    while (offset < file.size) {
      const blob = file.slice(offset, offset + s.chunk);
      let r, tries = 0;
      do { r = await sendChunk(s.upload, offset, blob); } while (!r.ok && ++tries < 3);
      if (!r.ok) { msg(pmsg, 'Upload gagal: ' + r.message); pprog.hidden = true; await api('upload.php', 'cancel', { upload: s.upload }); return; }
      offset = r.got;
      const p = Math.floor(offset / file.size * 100);
      $('#pdfFill').style.width = p + '%'; $('#pdfText').textContent = `${p}% · ${(offset / 1048576).toFixed(1)} / ${(file.size / 1048576).toFixed(1)} MB`;
    }
    $('#pdfText').textContent = 'Menyimpan…';
    const f = await api('upload.php', 'finish', { upload: s.upload });
    if (!f.ok) { msg(pmsg, f.message); pprog.hidden = true; return; }
    toast(f.message); setTimeout(() => location.reload(), 600);
  });

  // YouTube: ambil durasi lewat IFrame API sebelum disimpan
  const ytDuration = vid => new Promise(res => {
    const go = () => {
      const box = $('#ytProbe'); box.hidden = false; box.innerHTML = '<div id="ytProbeInner"></div>';
      const done = d => { box.hidden = true; box.innerHTML = ''; res(Math.round(d) || 0); };
      const t = setTimeout(() => done(0), 8000);
      const p = new YT.Player('ytProbeInner', { videoId: vid, width: 1, height: 1, events: { onReady: () => { clearTimeout(t); done(p.getDuration()); }, onError: () => { clearTimeout(t); done(0); } } });
    };
    if (window.YT && YT.Player) go();
    else { window.onYouTubeIframeAPIReady = go; const s = document.createElement('script'); s.src = 'https://www.youtube.com/iframe_api'; document.head.appendChild(s); }
  });
  $('#ytForm').addEventListener('submit', async e => {
    e.preventDefault();
    const url = e.target.url.value.trim(), btn = $('button', e.target);
    const m = url.match(/(?:youtu\.be\/|youtube\.com\/(?:watch\?(?:.*&)?v=|embed\/|shorts\/|live\/))([A-Za-z0-9_-]{11})/);
    if (!m) { msg(vmsg, 'Link YouTube tidak dikenali. Contoh: https://youtu.be/xxxxxxxxxxx'); return; }
    btn.disabled = true; msg(vmsg, 'Mengecek video YouTube…', true);
    const duration = await ytDuration(m[1]);
    const r = await api('content.php', 'video_url', { id: mid, url, duration });
    btn.disabled = false;
    if (!r.ok) { msg(vmsg, r.message); return; }
    toast(r.message); setTimeout(() => location.reload(), 600);
  });

  // Soal latihan
  const list = $('#qList'), form = $('#qForm'), L = ['A', 'B', 'C', 'D'];
  let qs = A.questions, editing = 0;
  const drawQs = () => {
    $('#qCount').textContent = qs.length + ' soal';
    list.innerHTML = qs.length ? qs.map((q, i) => `<li data-qid="${q.id}">
        <div class="q-text"><b>${i + 1}.</b> ${esc(q.q)}</div>
        <ul class="q-opts">${q.o.map((o, k) => `<li class="${k === q.a ? 'right' : ''}">${L[k]}. ${esc(o)}${k === q.a ? ' ✓' : ''}</li>`).join('')}</ul>
        ${q.e ? `<p class="q-exp">${esc(q.e)}</p>` : '<p class="q-exp muted">Belum ada pembahasan.</p>'}
        <div class="admin-acts">
          <button class="mini-btn" data-qmove="-1" type="button" ${i === 0 ? 'disabled' : ''}>▲</button>
          <button class="mini-btn" data-qmove="1" type="button" ${i === qs.length - 1 ? 'disabled' : ''}>▼</button>
          <button class="mini-btn" data-qedit type="button">Edit</button>
          <button class="mini-btn" data-qdel type="button">Hapus</button>
        </div></li>`).join('') : '<li class="empty">Belum ada soal untuk materi ini.</li>';
  };
  const resetForm = () => {
    editing = 0; form.reset(); $('#qFormTitle').textContent = 'Tambah soal'; $('#qSubmit').textContent = 'Tambah soal';
    $('#qCancel').hidden = true; msg($('#qMsg'), '');
  };
  list.addEventListener('click', async e => {
    const b = e.target.closest('button'); if (!b) return;
    const qid = +b.closest('[data-qid]').dataset.qid, i = qs.findIndex(q => q.id === qid);
    if (b.hasAttribute('data-qedit')) {
      const q = qs[i]; editing = qid;
      form.question.value = q.q; form.explanation.value = q.e;
      L.forEach((_, k) => { form['opt' + k].value = q.o[k] || ''; });
      form.querySelectorAll('[name=answer_idx]')[q.a].checked = true;
      $('#qFormTitle').textContent = `Edit soal no. ${i + 1}`; $('#qSubmit').textContent = 'Simpan soal'; $('#qCancel').hidden = false;
      form.scrollIntoView({ behavior: 'smooth' }); form.question.focus();
    } else if (b.hasAttribute('data-qdel')) {
      if (!(await confirmDialog('Hapus soal?', `Soal no. ${i + 1} akan dihapus permanen.`, 'Hapus'))) return;
      const r = await api('content.php', 'question_delete', { id: qid });
      toast(r.message); if (r.ok) { qs.splice(i, 1); if (editing === qid) resetForm(); drawQs(); }
    } else if (b.dataset.qmove) {
      const dir = +b.dataset.qmove, j = i + dir;
      const r = await api('content.php', 'question_move', { id: qid, dir });
      if (r.ok && j >= 0 && j < qs.length) { [qs[i], qs[j]] = [qs[j], qs[i]]; drawQs(); }
    }
  });
  $('#qCancel').addEventListener('click', resetForm);
  form.addEventListener('submit', async e => {
    e.preventDefault();
    const raw = L.map((_, k) => form['opt' + k].value.trim());
    const checked = form.querySelector('[name=answer_idx]:checked');
    if (!checked) { msg($('#qMsg'), 'Tandai jawaban yang benar.'); return; }
    if (!raw[+checked.value]) { msg($('#qMsg'), 'Pilihan yang ditandai benar masih kosong.'); return; }
    // Buang pilihan kosong, sesuaikan indeks jawaban benar
    const options = [], ansOld = +checked.value; let answer_idx = 0;
    raw.forEach((o, k) => { if (o) { if (k === ansOld) answer_idx = options.length; options.push(o); } });
    const data = { id: editing, materi_id: mid, question: form.question.value, options, answer_idx, explanation: form.explanation.value };
    const btn = $('#qSubmit'); btn.disabled = true;
    const r = await api('content.php', 'question_save', data);
    btn.disabled = false;
    if (!r.ok) { msg($('#qMsg'), r.message); return; }
    const q = { id: r.id, q: data.question.trim(), o: options, a: answer_idx, e: data.explanation.trim() };
    if (editing) qs[qs.findIndex(x => x.id === editing)] = q; else qs.push(q);
    toast(r.message); resetForm(); drawQs();
  });
  drawQs();
};

/* ---------- Moderasi (khusus admin, lihat api/admin.php) ---------- */
pages.moderasi = () => {
  const run = async (action, data, msg) => {
    if (msg && !(await confirmDialog('Yakin?', msg, 'Ya, lanjut'))) return;
    const r = await api('admin.php', action, data);
    toast(r.message);
    if (r.ok) setTimeout(() => location.reload(), 600);
  };
  document.addEventListener('click', e => {
    const item = e.target.closest('.mod-item'), b = e.target.closest('button');
    if (!b) return;
    if (item && b.dataset.mod) {
      const d = { type: item.dataset.type, id: +item.dataset.id };
      run(b.dataset.mod, d, b.dataset.mod === 'delete' ? 'Konten akan dihapus permanen.' : null);
    } else if (item && b.dataset.ban !== undefined) {
      const days = +b.dataset.ban;
      run('ban', { user_id: +item.dataset.uid, days }, `Blokir penulis dari komunitas & chat ${days ? days + ' hari' : 'secara permanen'}?`);
    } else if (b.hasAttribute('data-unban')) {
      run('unban', { user_id: +b.closest('[data-uid]').dataset.uid }, 'Buka blokir pengguna ini?');
    }
  });
};

/* ---------- Laporkan konten (dipakai komunitas & chat) ---------- */
function reportDialog(reasons, onSend) {
  const m = openModal(`<h3>Laporkan konten</h3><p>Kenapa konten ini perlu diperiksa admin?</p>
    <div class="pay">${reasons.map((r, k) => `<label><input type="radio" name="reason" value="${esc(r)}"${k ? '' : ' checked'}> ${esc(r)}</label>`).join('')}</div>
    <div class="row"><button class="btn ghost" data-close type="button">Batal</button><button class="btn" id="repGo" type="button">Laporkan</button></div>`);
  $('#repGo', m.el).addEventListener('click', async e => {
    e.target.disabled = true;
    const r = await onSend($('input[name=reason]:checked', m.el).value);
    m.close(); toast(r.message);
  });
}
const confirmDialog = (title, text, yes) => new Promise(res => {
  const m = openModal(`<h3>${esc(title)}</h3><p>${esc(text)}</p><div class="row"><button class="btn ghost" data-close type="button">Batal</button><button class="btn" id="cfYes" type="button">${esc(yes)}</button></div>`);
  $('#cfYes', m.el).addEventListener('click', () => { m.close(); res(true); });
  m.el.addEventListener('click', e => { if (e.target === m.el || e.target.closest('[data-close]')) res(false); });
});

/* ---------- Komunitas & chat: bagian bersama ---------- */
const PERSON = '<svg class="ic" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><circle cx="12" cy="8" r="4.2"/><path d="M4 21c0-4.4 3.6-7 8-7s8 2.6 8 7z"/></svg>';
const GROUP = '<svg class="ic" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><circle cx="12" cy="8" r="3.4"/><circle cx="5.5" cy="9.5" r="2.6"/><circle cx="18.5" cy="9.5" r="2.6"/><path d="M5.5 20c0-3.6 2.9-6.2 6.5-6.2s6.5 2.6 6.5 6.2zM1 19c0-2.6 1.8-4.6 4.4-4.9A7.8 7.8 0 0 0 3.6 19zm22 0c0-2.6-1.8-4.6-4.4-4.9a7.8 7.8 0 0 1 1.8 4.9z"/></svg>';
const clock = ts => {
  const d = new Date(ts), now = new Date();
  if (d.toDateString() === now.toDateString()) return d.toLocaleTimeString('id-ID', { hour: '2-digit', minute: '2-digit' });
  const y = new Date(now); y.setDate(now.getDate() - 1);
  if (d.toDateString() === y.toDateString()) return 'Kemarin';
  return d.toLocaleDateString('id-ID', { day: 'numeric', month: 'short' });
};

// Gambar dikecilkan & diubah ke JPEG di browser (maks 1600 px). Sekaligus membuang data EXIF,
// termasuk lokasi GPS dari foto HP. Server tetap memeriksa isinya benar-benar gambar.
function shrinkImage(file) {
  return new Promise((res, rej) => {
    const url = URL.createObjectURL(file), img = new Image();
    img.onload = () => {
      const k = Math.min(1, 1600 / Math.max(img.naturalWidth, img.naturalHeight));
      const c = document.createElement('canvas');
      c.width = Math.round(img.naturalWidth * k); c.height = Math.round(img.naturalHeight * k);
      const g = c.getContext('2d'); g.fillStyle = '#fff'; g.fillRect(0, 0, c.width, c.height);
      g.drawImage(img, 0, 0, c.width, c.height);
      URL.revokeObjectURL(url);
      c.toBlob(b => b ? res(b) : rej(new Error('Gambar tidak bisa diproses.')), 'image/jpeg', 0.85);
    };
    img.onerror = () => { URL.revokeObjectURL(url); rej(new Error('File ini bukan gambar yang bisa dibuka.')); };
    img.src = url;
  });
}
async function uploadImage(endpoint, query, blob) {
  try {
    const res = await fetch(`api/${endpoint}?action=upload_image${query}`, {
      method: 'POST', credentials: 'same-origin',
      headers: { 'Content-Type': 'application/octet-stream', 'X-CSRF-Token': BJ.csrf }, body: blob,
    });
    return await res.json();
  } catch (e) { return { ok: false, message: 'Gagal mengirim gambar. Coba lagi.' }; }
}
// Pemilih gambar dengan pratinjau kecil; get() -> Blob atau null
function imagePicker(input, thumb, removeBtn) {
  let blob = null;
  const clear = () => { blob = null; thumb.hidden = true; const i = $('img', thumb); if (i.src) URL.revokeObjectURL(i.src); i.removeAttribute('src'); input.value = ''; };
  input.addEventListener('change', async () => {
    const f = input.files[0]; if (!f) return;
    try { blob = await shrinkImage(f); } catch (e) { toast(e.message); clear(); return; }
    $('img', thumb).src = URL.createObjectURL(blob); thumb.hidden = false;
  });
  removeBtn.addEventListener('click', clear);
  return { get: () => blob, clear };
}
// Saran pengguna saat mengetik nama / @username
function userSuggest(input, list, onPick) {
  let t;
  input.addEventListener('input', () => {
    clearTimeout(t);
    t = setTimeout(async () => {
      const q = input.value.trim();
      if (q.replace('@', '').length < 2) { list.innerHTML = ''; return; }
      const r = await api('messages.php', 'find_users', { q });
      list.innerHTML = r.ok && r.users.length
        ? r.users.map(u => `<li><button type="button" data-u="${esc(u.username)}"><span class="avatar person">${PERSON}</span><span><b>${esc(u.name)}</b><small>@${esc(u.username)}</small></span></button></li>`).join('')
        : '<li class="muted">Tidak ada pengguna yang cocok.</li>';
    }, 250);
  });
  list.addEventListener('click', e => { const b = e.target.closest('[data-u]'); if (b) { onPick(b.dataset.u, $('b', b).textContent); list.innerHTML = ''; } });
}

// Mode layar penuh: tombol ⋮ membuka menu utama sebagai pop-up
function initDock() {
  const btn = $('#railToggle'); if (!btn) return;
  const scrim = document.createElement('div'); scrim.className = 'rail-scrim'; document.body.appendChild(scrim);
  const set = open => { document.body.classList.toggle('rail-open', open); btn.setAttribute('aria-expanded', open); if (open) { const a = $('#sideRail .rail a'); a && a.focus(); } };
  btn.addEventListener('click', e => { e.stopPropagation(); set(!document.body.classList.contains('rail-open')); });
  scrim.addEventListener('click', () => set(false));
  document.addEventListener('keydown', e => { if (e.key === 'Escape' && document.body.classList.contains('rail-open')) { set(false); btn.focus(); } });
}

/* ---------- Komunitas: Explore + Messages (lihat api/community.php & api/messages.php) ---------- */
pages.komunitas = () => {
  const root = $('#cm');
  let tab = root.dataset.tab, q = '', openReply = null, posts = [], convs = [], loading = false, qTimer, isAdmin = false, reasons = [];
  const feed = $('#feed'), convList = $('#convList'), badge = $('#unreadBadge');
  const svg = n => ({ comment: '<svg class="ic" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M4 4h16a2 2 0 0 1 2 2v9a2 2 0 0 1-2 2h-8l-5 4v-4H4a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2z"/></svg>', heart: '<svg class="ic" viewBox="0 0 24 24" fill="currentColor"><path d="M12 21s-8-4.9-8-11a4.5 4.5 0 0 1 8-2.8A4.5 4.5 0 0 1 20 10c0 6.1-8 11-8 11z"/></svg>' }[n]);
  const setBadge = n => { badge.hidden = !n; badge.textContent = n > 99 ? '99+' : n; };

  const showTab = t => {
    tab = t; root.dataset.tab = t;
    $$('.cm-tabs button').forEach(b => b.setAttribute('aria-selected', b.dataset.tab === t));
    $$('[data-pane]', root).forEach(el => { el.hidden = el.dataset.pane !== t; });
    $('#cmFilter').placeholder = t === 'explore' ? 'Cari postingan, nama, atau @username' : 'Cari chat';
    history.replaceState(null, '', t === 'messages' ? '?tab=messages' : location.pathname);
    t === 'explore' ? loadFeed() : loadConvs();
  };

  /* Explore */
  const renderFeed = () => {
    if (!posts.length) {
      feed.innerHTML = `<p class="empty">${q ? 'Tidak ada postingan yang cocok.' : 'Belum ada postingan. Tulis yang pertama lewat kolom di bawah!'}</p>`;
      return;
    }
    feed.innerHTML = posts.map(p => `
      <article class="post${p.hidden ? ' is-hidden' : ''}" data-id="${p.id}">
        <span class="avatar person">${PERSON}</span>
        <div class="post-main">
          <h3>${esc(p.name)}<span>@${esc(p.user || '')} · ${ago(p.ts)}</span>${p.hidden ? '<span class="tag-hidden">Disembunyikan</span>' : ''}</h3>
          ${p.text ? `<p>${esc(p.text)}</p>` : ''}
          ${p.image ? `<a class="post-img" href="${p.image}" target="_blank" rel="noopener"><img src="${p.image}" alt="Gambar dari ${esc(p.name)}" loading="lazy"></a>` : ''}
          <div class="acts">
            <button class="c-btn" data-act="reply" type="button" aria-label="Balas">${svg('comment')}${p.replies.length || ''}</button>
            <button class="l-btn ${p.liked ? 'on' : ''}" data-act="like" type="button" aria-pressed="${p.liked}" aria-label="Suka">${svg('heart')}${p.likes || ''}</button>
            <span class="post-more">
              ${p.mine ? '' : '<button type="button" data-act="dm">Kirim pesan</button>'}
              ${p.mine || isAdmin ? '<button type="button" data-act="delete">Hapus</button>' : ''}
              ${p.mine ? '' : '<button type="button" data-act="report">Laporkan</button>'}
            </span>
          </div>
          <div class="replies">
            ${p.replies.map(r => `<div class="reply${r.hidden ? ' is-hidden' : ''}" data-rid="${r.id}"><b>${esc(r.n)}</b>${esc(r.t)}
              <span class="reply-acts">${r.mine || isAdmin ? '<button type="button" data-act="del-reply">hapus</button>' : ''}${r.mine ? '' : '<button type="button" data-act="report-reply">laporkan</button>'}</span></div>`).join('')}
            ${openReply === p.id ? '<form class="reply-form"><input placeholder="Tulis balasan…" maxlength="150" aria-label="Balasan"><button class="btn small">Kirim</button></form>' : ''}
          </div>
        </div>
      </article>`).join('');
    const f = $('.reply-form input', feed); f && f.focus();
  };
  const loadFeed = async () => {
    if (loading) return; loading = true;
    const r = await api('community.php', 'list', { q });
    loading = false;
    if (!r.ok) { feed.innerHTML = `<p class="empty">${esc(r.message)}</p>`; return; }
    posts = r.posts; isAdmin = r.admin; reasons = r.reasons; setBadge(r.unread); renderFeed();
  };
  feed.addEventListener('click', async e => {
    const b = e.target.closest('[data-act]'); if (!b) return;
    const art = b.closest('.post'), p = posts.find(x => x.id == art.dataset.id);
    const act = b.dataset.act;
    if (act === 'reply') { openReply = openReply === p.id ? null : p.id; renderFeed(); return; }
    if (act === 'report') { reportDialog(reasons, reason => api('community.php', 'report', { type: 'post', id: p.id, reason })); return; }
    if (act === 'report-reply') {
      const rid = +b.closest('[data-rid]').dataset.rid;
      reportDialog(reasons, reason => api('community.php', 'report', { type: 'reply', id: rid, reason })); return;
    }
    if (act === 'del-reply') {
      const rid = +b.closest('[data-rid]').dataset.rid;
      if (await confirmDialog('Hapus balasan?', 'Balasan ini akan dihapus permanen.', 'Hapus')) { const r = await api('community.php', 'delete_reply', { reply_id: rid }); toast(r.message); loadFeed(); }
      return;
    }
    if (act === 'delete') {
      if (await confirmDialog('Hapus postingan?', 'Postingan, gambarnya, dan semua balasannya akan dihapus.', 'Hapus')) { const r = await api('community.php', 'delete', { post_id: p.id }); toast(r.message); loadFeed(); }
      return;
    }
    b.disabled = true;
    if (act === 'like') {
      const r = await api('community.php', 'like', { post_id: p.id });
      if (r.ok) { p.liked = r.liked; p.likes = r.likes; renderFeed(); } else toast(r.message);
    } else if (act === 'dm') {
      const r = await api('messages.php', 'open_dm', { username: p.user });
      if (r.ok) { location.href = 'chat.php?c=' + r.conv; return; }
      toast(r.message);
    }
    b.disabled = false;
  });
  feed.addEventListener('submit', async e => {
    e.preventDefault();
    const form = e.target, p = posts.find(x => x.id == form.closest('.post').dataset.id), v = $('input', form).value.trim();
    if (!v) return;
    $('button', form).disabled = true;
    const r = await api('community.php', 'reply', { post_id: p.id, text: v });
    toast(r.message);
    if (r.ok) { openReply = null; loadFeed(); } else $('button', form).disabled = false;
  });

  const picker = imagePicker($('#postImage'), $('#postThumb'), $('#thumbRemove'));
  $('#composer').addEventListener('submit', async e => {
    e.preventDefault();
    const inp = $('#postText'), v = inp.value.trim(), btn = $('button[type=submit]', e.target), blob = picker.get();
    if (!v && !blob) { toast('Tulis sesuatu dulu ya'); inp.focus(); return; }
    btn.disabled = true;
    let image = null;
    if (blob) {
      const u = await uploadImage('community.php', '', blob);
      if (!u.ok) { btn.disabled = false; toast(u.message); return; }
      image = u.image;
    }
    const r = await api('community.php', 'create', { text: v, image });
    btn.disabled = false; toast(r.message);
    if (r.ok) { inp.value = ''; picker.clear(); q = ''; $('#cmFilter').value = ''; loadFeed(); }
  });

  /* Messages */
  const renderConvs = () => {
    const list = q ? convs.filter(c => c.title.toLowerCase().includes(q.toLowerCase())) : convs;
    if (!list.length) {
      convList.innerHTML = `<li class="empty">${q ? 'Tidak ada chat yang cocok.' : 'Belum ada chat. Tekan "Chat baru" untuk mengirim pesan ke teman atau membuat grup.'}</li>`;
      return;
    }
    convList.innerHTML = list.map(c => `
      <li><a class="conv${c.unread ? ' has-unread' : ''}" href="chat.php?c=${c.id}">
        <span class="avatar person">${c.type === 'dm' ? PERSON : GROUP}</span>
        <span class="conv-text"><b>${esc(c.title)}</b><span>${c.preview ? esc(c.preview) : '<i>Belum ada pesan</i>'}</span></span>
        <span class="conv-meta">${c.ts ? `<time>${clock(c.ts)}</time>` : ''}${c.unread ? `<span class="count" aria-label="${c.unread} pesan belum dibaca">${c.unread > 99 ? '99+' : c.unread}</span>` : ''}</span>
      </a></li>`).join('');
  };
  const loadConvs = async () => {
    const r = await api('messages.php', 'list');
    if (!r.ok) { convList.innerHTML = `<li class="empty">${esc(r.message)}</li>`; return; }
    convs = r.convs; setBadge(r.unread);
    if (tab === 'messages') renderConvs();
  };

  // Chat baru: chat pribadi lewat @username, atau grup baru
  $('#newChat').addEventListener('click', () => {
    const picked = new Map();
    const m = openModal(`<h3>Chat baru</h3>
      <div class="seg nc-seg" role="tablist"><button type="button" class="on" data-nc="dm">Chat pribadi</button><button type="button" data-nc="group">Grup baru</button></div>
      <div data-ncp="dm">
        <label class="nc-label">Cari nama atau @username<input id="ncUser" type="text" placeholder="mis. @budi" autocomplete="off"></label>
        <ul class="suggest" id="ncList"></ul>
      </div>
      <div data-ncp="group" hidden>
        <label class="nc-label">Nama grup<input id="ncName" type="text" maxlength="40" placeholder="mis. Belajar Jurnal Umum"></label>
        <label class="nc-label">Tambah anggota<input id="ncMember" type="text" placeholder="Cari nama atau @username" autocomplete="off"></label>
        <ul class="suggest" id="ncMList"></ul>
        <div class="chips" id="ncChips"></div>
        <p class="form-msg" id="ncMsg" role="alert"></p>
        <div class="row"><button class="btn ghost" data-close type="button">Batal</button><button class="btn" id="ncCreate" type="button">Buat grup</button></div>
      </div>`);
    const el = m.el;
    $$('[data-nc]', el).forEach(b => b.addEventListener('click', () => {
      $$('[data-nc]', el).forEach(x => x.classList.toggle('on', x === b));
      $$('[data-ncp]', el).forEach(p => { p.hidden = p.dataset.ncp !== b.dataset.nc; });
      $(b.dataset.nc === 'dm' ? '#ncUser' : '#ncName', el).focus();
    }));
    userSuggest($('#ncUser', el), $('#ncList', el), async u => {
      const r = await api('messages.php', 'open_dm', { username: u });
      if (r.ok) location.href = 'chat.php?c=' + r.conv; else toast(r.message);
    });
    const drawChips = () => { $('#ncChips', el).innerHTML = [...picked].map(([u, n]) => `<span class="chip-user">${esc(n)} <small>@${esc(u)}</small><button type="button" data-rm="${esc(u)}" aria-label="Hapus ${esc(n)}">×</button></span>`).join(''); };
    userSuggest($('#ncMember', el), $('#ncMList', el), (u, n) => { picked.set(u, n); drawChips(); const i = $('#ncMember', el); i.value = ''; i.focus(); });
    $('#ncChips', el).addEventListener('click', e => { const b = e.target.closest('[data-rm]'); if (b) { picked.delete(b.dataset.rm); drawChips(); } });
    $('#ncCreate', el).addEventListener('click', async e => {
      const name = $('#ncName', el).value.trim(), msgEl = $('#ncMsg', el);
      if (name.length < 2) { msgEl.textContent = 'Isi nama grup dulu (minimal 2 karakter).'; $('#ncName', el).focus(); return; }
      e.target.disabled = true;
      const r = await api('messages.php', 'create_group', { name, members: [...picked.keys()] });
      if (r.ok) { location.href = 'chat.php?c=' + r.conv; return; }
      e.target.disabled = false; msgEl.textContent = r.message;
    });
  });

  /* Tab, cari */
  $$('.cm-tabs button').forEach(b => b.addEventListener('click', () => { if (b.dataset.tab !== tab) showTab(b.dataset.tab); }));
  $('#searchToggle').addEventListener('click', e => {
    const s = $('#cmSearch'); s.hidden = !s.hidden; e.currentTarget.setAttribute('aria-expanded', !s.hidden);
    if (!s.hidden) $('#cmFilter').focus();
    else if (q) { q = ''; $('#cmFilter').value = ''; tab === 'explore' ? loadFeed() : renderConvs(); }
  });
  $('#cmFilter').addEventListener('input', e => {
    q = e.target.value.trim(); clearTimeout(qTimer);
    qTimer = setTimeout(() => tab === 'explore' ? loadFeed() : renderConvs(), 300);
  });

  showTab(tab);
  // Badge & daftar chat diperbarui berkala
  setInterval(() => { if (!document.hidden) loadConvs(); }, 10000);
  document.addEventListener('visibilitychange', () => { if (!document.hidden) loadConvs(); });
};

/* ---------- Chat dalam satu ruang (lihat api/chat.php) ---------- */
pages.chat = () => {
  const cv = $('#cv'); if (!cv) return;
  const conv = +cv.dataset.conv, type = cv.dataset.type;
  const box = $('#messages');
  const time = ts => new Date(ts).toLocaleTimeString('id-ID', { hour: '2-digit', minute: '2-digit' });
  const POLL_MS = 3000;
  let lastId = 0, firstId = 0, first = true, busy = false, isAdmin = false, reasons = [];

  const bubble = m => m.sys
    ? `<p class="sys-line" data-mid="${m.id}"><b>${m.me ? 'Kamu' : esc(m.who)}</b> ${esc(m.t)} · ${time(m.ts)}</p>`
    : `<div class="msg ${m.me ? 'me' : ''}${m.hidden ? ' is-hidden' : ''}" data-mid="${m.id}"><span class="avatar person">${PERSON}</span><div class="bubble">${m.me || type === 'dm' ? '' : `<b>${esc(m.who)}</b>`}${m.img ? `<a class="msg-img" href="${m.img}" target="_blank" rel="noopener"><img src="${m.img}" alt="Gambar dari ${esc(m.who)}" loading="lazy"></a>` : ''}${m.t ? `<span class="msg-text">${esc(m.t)}</span>` : ''}<small>${time(m.ts)}
    <span class="msg-acts">${m.me || isAdmin ? '<button type="button" data-act="del">hapus</button>' : ''}${m.me ? '' : '<button type="button" data-act="report">laporkan</button>'}</span></small></div></div>`;
  // Ambil pesan baru sejak lastId lalu tambahkan ke bawah; buang pesan yang sudah dihapus/disembunyikan
  const poll = async () => {
    if (busy || document.hidden) return;
    busy = true;
    const r = await api('chat.php', 'list', { conv, after: lastId, from: firstId });
    busy = false;
    if (!r.ok) { if (first) box.innerHTML = `<p class="empty">${esc(r.message)}</p>`; return; }
    isAdmin = r.admin; reasons = r.reasons;
    if (r.alive) { const keep = new Set(r.alive); $$('[data-mid]', box).forEach(el => { if (!keep.has(+el.dataset.mid)) el.remove(); }); }
    if (first) { box.innerHTML = r.messages.length ? '' : `<p class="empty" id="chatEmpty">${type === 'dm' ? 'Belum ada pesan. Sapa dia duluan!' : 'Belum ada pesan. Sapa teman-temanmu!'}</p>`; first = false; if (r.messages.length) firstId = r.messages[0].id; }
    if (!firstId && r.messages.length) firstId = r.messages[0].id;
    if (!r.messages.length) return;
    const nearBottom = box.scrollHeight - box.scrollTop - box.clientHeight < 80;
    const empty = $('#chatEmpty'); empty && empty.remove();
    box.insertAdjacentHTML('beforeend', r.messages.map(bubble).join(''));
    lastId = r.messages[r.messages.length - 1].id;
    if (nearBottom || r.messages.some(m => m.me)) box.scrollTop = box.scrollHeight;
    // Gambar yang baru dimuat menambah tinggi; tetap di bawah
    $$('img', box).forEach(i => { if (!i.complete) i.addEventListener('load', () => { if (box.scrollHeight - box.scrollTop - box.clientHeight < 400) box.scrollTop = box.scrollHeight; }, { once: true }); });
  };

  const picker = imagePicker($('#chatImage'), $('#chatThumb'), $('#chatThumbRemove'));
  $('#chatForm').addEventListener('submit', async e => {
    e.preventDefault();
    const inp = $('#msg'), v = inp.value.trim(), blob = picker.get(), send = $('.send', e.target);
    if (!v && !blob) return;
    send.disabled = true;
    let image = null;
    if (blob) {
      const u = await uploadImage('chat.php', '&conv=' + conv, blob);
      if (!u.ok) { send.disabled = false; toast(u.message); return; }
      image = u.image;
    }
    inp.value = '';
    const r = await api('chat.php', 'send', { conv, text: v, image });
    send.disabled = false;
    if (!r.ok) { inp.value = v; toast(r.message); return; }
    picker.clear(); inp.focus();
    poll();
  });
  box.addEventListener('click', async e => {
    const b = e.target.closest('[data-act]'); if (!b) return;
    const id = +b.closest('[data-mid]').dataset.mid;
    if (b.dataset.act === 'report') { reportDialog(reasons, reason => api('chat.php', 'report', { id, reason })); return; }
    if (await confirmDialog('Hapus pesan?', 'Pesan ini akan dihapus untuk semua orang.', 'Hapus')) {
      const r = await api('chat.php', 'delete', { id });
      toast(r.message);
      if (r.ok) { const el = $(`[data-mid="${id}"]`, box); el && el.remove(); }
    }
  });

  // Emoji
  const panel = $('#emojiPanel'), eBtn = $('#emojiBtn');
  const setEmoji = open => { panel.hidden = !open; eBtn.setAttribute('aria-expanded', open); };
  eBtn.addEventListener('click', e => { e.stopPropagation(); setEmoji(panel.hidden); });
  panel.addEventListener('click', e => { if (e.target.tagName === 'BUTTON') { const i = $('#msg'); i.value += e.target.textContent; i.focus(); setEmoji(false); } });
  document.addEventListener('click', e => { if (!panel.contains(e.target)) setEmoji(false); });

  // Menu grup (⋮): anggota & keluar
  const mBtn = $('#convMenuBtn');
  if (mBtn) {
    const menu = $('#convMenu');
    const setMenu = open => { menu.hidden = !open; mBtn.setAttribute('aria-expanded', open); };
    mBtn.addEventListener('click', e => { e.stopPropagation(); setMenu(menu.hidden); });
    document.addEventListener('click', e => { if (!menu.contains(e.target)) setMenu(false); });
    document.addEventListener('keydown', e => { if (e.key === 'Escape' && !menu.hidden) { setMenu(false); mBtn.focus(); } });

    $('#membersBtn').addEventListener('click', async () => {
      setMenu(false);
      const r = await api('messages.php', 'members', { conv });
      if (!r.ok) { toast(r.message); return; }
      if (r.public) {
        openModal(`<h3>${esc($('#convTitle').textContent)}</h3><p>Grup umum ini berisi semua pengguna Bijakun (${r.count} orang). Untuk ngobrol dengan teman tertentu, buat grup sendiri lewat <b>Chat baru</b> di tab Messages.</p><div class="row"><button class="btn" data-close type="button">Oke</button></div>`);
        return;
      }
      const m = openModal(`<h3>Anggota grup <small class="muted">(${r.members.length})</small></h3>
        ${r.owner ? `<label class="nc-label">Nama grup<span class="inline-edit"><input id="gName" type="text" maxlength="40" value="${esc($('#convTitle').textContent)}"><button class="btn small ghost" id="gRename" type="button">Simpan</button></span></label>` : ''}
        <ul class="member-list">${r.members.map(u => `<li><span class="avatar person">${PERSON}</span><span><b>${esc(u.name)}${u.me ? ' (kamu)' : ''}</b><small>@${esc(u.username)}${u.owner ? ' · pembuat grup' : ''}</small></span></li>`).join('')}</ul>
        <label class="nc-label">Tambah anggota<input id="gAdd" type="text" placeholder="Cari nama atau @username" autocomplete="off"></label>
        <ul class="suggest" id="gList"></ul>
        <div class="row"><button class="btn ghost" data-close type="button">Tutup</button></div>`);
      userSuggest($('#gAdd', m.el), $('#gList', m.el), async u => {
        const x = await api('messages.php', 'add_member', { conv, username: u });
        toast(x.message);
        if (x.ok) { m.close(); poll(); }
      });
      const rn = $('#gRename', m.el);
      rn && rn.addEventListener('click', async () => {
        const x = await api('messages.php', 'rename', { conv, name: $('#gName', m.el).value.trim() });
        toast(x.message);
        if (x.ok) { $('#convTitle').textContent = x.name; document.title = x.name + ' · Bijakun'; m.close(); poll(); }
      });
    });
    const lv = $('#leaveBtn');
    lv && lv.addEventListener('click', async () => {
      setMenu(false);
      if (!(await confirmDialog('Keluar dari grup?', 'Kamu tidak akan menerima pesan dari grup ini lagi. Anggota lain bisa menambahkanmu kembali.', 'Keluar'))) return;
      const r = await api('messages.php', 'leave', { conv });
      toast(r.message);
      if (r.ok) setTimeout(() => { location.href = 'komunitas.php?tab=messages'; }, 500);
    });
  }

  document.addEventListener('visibilitychange', () => { if (!document.hidden) poll(); });
  poll();
  setInterval(poll, POLL_MS);
  $('#msg').focus({ preventScroll: true });
};

/* ---------- Statistik ---------- */
pages.statistik = () => {
  // Semua angka di halaman ini dari database (lihat statistik.php & includes/learning.php)
  const streak = BJ.stats.streak;
  const initials = n => n.trim().split(/\s+/).map(w => w[0]).join('').slice(0, 2).toUpperCase();
  const colors = ['#f4a6a0', '#8fb5ea', '#f0c93c', '#7ad3b0', '#c3a6f0', '#f6a86b'];

  const drawLb = period => {
    const rows = (BJ.leaderboard && BJ.leaderboard[period]) || [];
    $('#lbList').innerHTML = rows.length ? rows.map(r => `<li class="${r.me ? 'me' : ''}"><span class="rank">${r.rank}</span><span class="avatar" style="background:${colors[r.name.length % colors.length]}">${esc(initials(r.name))}</span><b>${esc(r.name)}${r.me ? ' (kamu)' : ''}</b><span>${rp(r.xp)} XP</span><span class="streak">${svgFlame()}${r.streak} hari</span></li>`).join('')
      : '<li class="empty">Belum ada data peringkat.</li>';
  };
  const svgFlame = () => '<svg class="ic" viewBox="0 0 24 24" fill="currentColor"><path d="M12 2s5 4 5 9.5a5 5 0 0 1-10 0c0-1.5.6-2.7 1.4-3.6C8.6 9 9.5 9.700 10 10c0-3 .5-5.5 2-8z"/></svg>';
  $$('.seg button').forEach(b => b.addEventListener('click', () => { $$('.seg button').forEach(x => x.classList.toggle('on', x === b)); drawLb(b.dataset.period); }));
  drawLb('week');

  // penguasaan materi
  const p = getProg(), ids = (BJ.order || Object.keys(BJ.materi)).map(String);
  const items = ids.map(id => ({ id, name: BJ.materi[id].name, v: p[id].l })).sort((a, b) => b.v - a.v);
  // Overall = rata-rata progres teori (video) dan latihan soal semua materi
  const avg = Math.round(ids.reduce((s, id) => s + (p[id].t + p[id].l) / 2, 0) / ids.length);
  const col = v => v >= 85 ? '#4fd1a5' : v >= 70 ? '#f6c343' : v >= 55 ? '#ff9f68' : '#ff6b7a';
  $('#master').innerHTML = items.map(x => `<div class="m-row" style="--c:${col(x.v)}"><span>${esc(x.name)}</span><span class="bar"><i class="fill" style="width:0" data-w="${x.v}"></i></span><b>${x.v}%</b></div>`).join('');
  requestAnimationFrame(() => setTimeout(() => $$('#master .fill').forEach(f => f.style.width = f.dataset.w + '%'), 50));
  const circ = 326.7;
  setTimeout(() => { $('#dFg').style.strokeDashoffset = circ * (1 - avg / 100); }, 80);
  let n = 0; const dp = $('#dPct'), tick = setInterval(() => { n = Math.min(avg, n + 2); dp.textContent = n + '%'; if (n >= avg) clearInterval(tick); }, 16);
  $('#dLabel').textContent = avg >= 85 ? 'Sangat Baik' : avg >= 65 ? 'Baik' : 'Perlu ditingkatkan';
  const best = items[0], worst = items[items.length - 1];
  $('#strongName').textContent = best.name; $('#strongPct').textContent = best.v + '%'; $('#strongTxt').textContent = 'Kamu menguasai materi ini dengan baik!';
  $('#weakName').textContent = worst.name; $('#weakPct').textContent = worst.v + '%'; $('#weakTxt').textContent = 'Latihan lagi supaya nilai materi ini naik.';
  $('#recoBtn').href = 'latihan.php?m=' + worst.id;

  // achievement
  const done = ids.filter(id => p[id].t >= 100).length;
  const ach = [
    ['🔥', '7 Hari Streak', 'Belajar 7 hari berturut-turut', streak >= 7],
    ['📘', '3 Materi Selesai', 'Tonton 3 video sampai habis', done >= 3],
    ['🎯', '10 Soal Dikerjakan', 'Kerjakan 10 soal latihan', BJ.stats.answered >= 10],
    ['👑', 'Akurasi 90%+', 'Raih skor 90% di satu materi', items.some(x => x.v >= 90)],
    ['📺', '3 Live Ditonton', 'Tonton 3 sesi live teaching sampai selesai', (BJ.stats.liveDone || 0) >= 3],
    ['🎓', 'Lulus Bijakun', 'Terbitkan sertifikat kelulusan', !!BJ.stats.certified],
  ];
  $('#ach').innerHTML = ach.map(a => `<div class="${a[3] ? 'got' : ''}" title="${esc(a[2])}"><span class="em">${a[0]}</span><b>${a[1]}</b>${a[3] ? 'Tercapai' : 'Belum'}</div>`).join('');
  $('#achCount').textContent = ach.filter(a => a[3]).length + ' dari ' + ach.length + ' tercapai';

  // riwayat quiz
  const hist = BJ.history || [];
  if (!hist.length) $('#hist').innerHTML = '<tr><td colspan="4" class="muted">Belum ada riwayat. Kerjakan latihan soal pertamamu!</td></tr>';
  else $('#hist').innerHTML = hist.slice(0, 6).map(h => { const [st, c] = statusOf(h.score); return `<tr><td>${new Date(h.ts).toLocaleDateString('id-ID', { day: 'numeric', month: 'short', year: 'numeric' })}</td><td>${esc(h.topic)}</td><td>${h.score}/100</td><td><span class="dotc" style="background:${c}"></span>${st}</td></tr>`; }).join('');

  // tips
  const tips = ['“Sedikit demi sedikit, lama-lama jadi paham.”', 'Cek selalu: total debit harus sama dengan total kredit.', 'Kerjakan satu latihan soal sebelum tidur untuk memperkuat ingatan.', 'Tulis ulang persamaan dasar akuntansi dari ingatan. Itu latihan yang bagus.'];
  let ti = 0; const tt = $('#tipText'); tt.textContent = tips[0];
  $('#tipNext').addEventListener('click', () => { ti = (ti + 1) % tips.length; tt.textContent = tips[ti]; });
};

/* ---------- To Do + Kalender ---------- */
pages.todo = () => {
  // Target harian hari ini (database, lihat api/todo.php). Besok daftarnya mulai kosong lagi.
  let tasks = BJ.tasks || [];
  const list = $('#taskList');
  const drawTasks = () => {
    list.innerHTML = tasks.length ? tasks.map(t => `<li class="task ${t.type} ${t.done ? 'done' : ''}" data-id="${t.id}"><label><input type="checkbox" ${t.done ? 'checked' : ''}><span><span class="t">${t.type === 'video' ? 'Video Pembelajaran' : 'Latihan Soal'}</span><small>${esc(t.s)}</small></span></label><button class="del" type="button" aria-label="Hapus target">×</button></li>`).join('') : '<li class="empty">Belum ada target hari ini. Tambahkan satu di bawah.</li>';
    const d = tasks.filter(t => t.done).length;
    $('#tFill').style.width = (tasks.length ? d / tasks.length * 100 : 0) + '%';
    $('#tText').textContent = `${d} dari ${tasks.length} selesai`;
  };
  const taskApi = async (action, data) => {
    const r = await api('todo.php', action, data);
    if (!r.ok) { toast(r.message); drawTasks(); return false; }
    tasks = r.tasks; drawTasks(); return true;
  };
  list.addEventListener('change', async e => {
    const id = +e.target.closest('.task').dataset.id;
    if (await taskApi('toggle', { id, done: e.target.checked }) && tasks.length && tasks.every(x => x.done)) {
      toast('Semua target hari ini selesai. Kerja bagus!');
    }
  });
  list.addEventListener('click', e => { if (e.target.matches('.del')) taskApi('delete', { id: +e.target.closest('.task').dataset.id }); });
  $('#taskForm').addEventListener('submit', async e => {
    e.preventDefault(); const inp = $('#taskText'), v = inp.value.trim();
    if (!v) { toast('Isi nama targetnya dulu'); inp.focus(); return; }
    if (await taskApi('add', { type: $('#taskType').value, label: v })) inp.value = '';
  });
  drawTasks();

  // kalender: jadwal live teaching dibuat admin (api/live.php), pengingat di database
  const DOW = ['Min', 'Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab'], MONTHS = ['Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
  const ADMIN = !!BJ.live.admin;
  let EV = {}; // 'YYYY-MM-DD' -> {date, who, topic, time, color}
  const setSchedule = list => { EV = {}; list.forEach(e => { EV[e.date] = e; }); };
  setSchedule(BJ.live.schedule || []);
  const key = dt => `${dt.getFullYear()}-${dt.getMonth() + 1}-${dt.getDate()}`;
  const iso = dt => `${dt.getFullYear()}-${String(dt.getMonth() + 1).padStart(2, '0')}-${String(dt.getDate()).padStart(2, '0')}`;
  const evOf = (y, m, d) => EV[iso(new Date(y, m, d))] || null;
  const initial = who => (who.trim().split(/\s+/).pop() || '?')[0].toUpperCase();
  const today = new Date();
  let view = new Date(today.getFullYear(), today.getMonth(), 1), sel = new Date(today), weekly = false;
  let reminders = BJ.reminders || [];
  $('#dow').innerHTML = DOW.map(d => `<span>${d}</span>`).join('');

  const drawCal = () => {
    const y = view.getFullYear(), m = view.getMonth(), first = new Date(y, m, 1).getDay(), total = new Date(y, m + 1, 0).getDate();
    $('#monthLabel').textContent = `${MONTHS[m]} ${y}`;
    const selRow = sel.getMonth() === m && sel.getFullYear() === y ? Math.floor((first + sel.getDate() - 1) / 7) : 0;
    let h = '';
    for (let i = 0; i < first; i++) h += `<button class="off ${weekly && Math.floor(i / 7) !== selRow ? 'hide' : ''}" tabindex="-1" aria-hidden="true"></button>`;
    for (let d = 1; d <= total; d++) {
      const dt = new Date(y, m, d), ev = evOf(y, m, d), row = Math.floor((first + d - 1) / 7);
      const cls = [ev ? 'ev' : '', key(dt) === key(today) ? 'today' : '', key(dt) === key(sel) ? 'sel' : '', weekly && row !== selRow ? 'hide' : ''].join(' ');
      h += `<button class="${cls}" data-d="${d}" aria-label="${d} ${MONTHS[m]}${ev ? ', ada live teaching' : ''}">${d}</button>`;
    }
    $('#days').innerHTML = h;
    // Daftar kiri: hanya jadwal yang sudah dibuat admin di bulan yang sedang dilihat
    const prefix = `${y}-${String(m + 1).padStart(2, '0')}-`;
    const month = Object.values(EV).filter(e => e.date.startsWith(prefix)).sort((a, b) => a.date.localeCompare(b.date));
    $('#liveList').innerHTML = month.length
      ? month.map(e => { const d = +e.date.slice(8); return `<li><button type="button" data-d="${d}"><span class="av" style="background:${e.color}">${esc(initial(e.who))}</span><span><b>${MONTHS[m].slice(0, 3)} ${d} · ${esc(e.time)}</b><small>${esc(e.who)} · ${esc(e.topic)}</small></span></button></li>`; }).join('')
      : `<li class="live-empty">Belum ada jadwal live teaching bulan ini.${ADMIN ? '<br>Pilih tanggal di kalender untuk menambah jadwal.' : ''}</li>`;
    drawDetail();
  };

  // Admin: tambah / ubah / hapus jadwal lewat dialog
  const editSchedule = ev => {
    const date = iso(sel), label = sel.toLocaleDateString('id-ID', { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' });
    const teachers = [...new Set(Object.values(EV).map(e => e.who))];
    const m = openModal(`<h3>${ev ? 'Ubah' : 'Tambah'} jadwal live</h3><p class="muted">${esc(label)}</p>
      <form class="admin-form live-form" id="schedForm" autocomplete="off">
        <label>Pengajar<input name="teacher" maxlength="60" required list="dlTeacher" value="${ev ? esc(ev.who) : ''}" placeholder="mis. Nama Pengajar"></label>
        <label>Topik<input name="topic" maxlength="120" required list="dlTopic" value="${ev ? esc(ev.topic) : ''}" placeholder="mis. Neraca Saldo"></label>
        <label>Jam (WIB)<input name="time" type="time" required value="${ev ? ev.time.replace('.', ':') : '19:00'}"></label>
        <datalist id="dlTeacher">${teachers.map(t => `<option value="${esc(t)}">`).join('')}</datalist>
        <datalist id="dlTopic">${(BJ.live.topics || []).map(t => `<option value="${esc(t)}">`).join('')}</datalist>
        <div class="row"><button class="btn ghost" data-close type="button">Batal</button><button class="btn" type="submit">Simpan</button></div>
      </form>`);
    $('#schedForm', m.el).addEventListener('submit', async e => {
      e.preventDefault();
      const f = e.target, btn = $('button[type=submit]', f); btn.disabled = true;
      const r = await api('live.php', 'schedule_save', { date, teacher: f.teacher.value, topic: f.topic.value, time: f.time.value });
      btn.disabled = false; toast(r.message);
      if (r.ok) { setSchedule(r.schedule); m.close(); drawCal(); }
    });
  };
  const deleteSchedule = async () => {
    if (!(await confirmDialog('Hapus jadwal?', 'Jadwal ini beserta video, komentar, dan pengingat pengguna akan dihapus.', 'Hapus'))) return;
    const r = await api('live.php', 'schedule_delete', { date: iso(sel) });
    toast(r.message);
    if (r.ok) { setSchedule(r.schedule); drawCal(); }
  };
  const drawDetail = () => {
    const ev = evOf(sel.getFullYear(), sel.getMonth(), sel.getDate()), label = sel.toLocaleDateString('id-ID', { weekday: 'long', day: 'numeric', month: 'long' });
    const box = $('#dayDetail');
    box.classList.toggle('has-live', !!ev);
    if (!ev) {
      delete box.dataset.href;
      box.innerHTML = `<p><b>${label}</b><br><span class="muted">Tidak ada live teaching di tanggal ini.</span></p>`
        + (ADMIN ? '<div class="dd-acts"><button class="btn small" id="schedAdd" type="button">+ Tambah jadwal</button></div>' : '');
      if (ADMIN) $('#schedAdd').addEventListener('click', () => editSchedule(null));
      return;
    }
    const on = reminders.includes(key(sel));
    const past = new Date(sel.getFullYear(), sel.getMonth(), sel.getDate()) < new Date(today.getFullYear(), today.getMonth(), today.getDate());
    // Kotak ini bisa diklik untuk membuka ruang live (live.php): satu video + komentar
    box.dataset.href = `live.php?d=${iso(sel)}`;
    box.innerHTML = `<p><b>${label}</b><br>Live teaching ${esc(ev.topic)} bersama ${esc(ev.who)}, pukul ${esc(ev.time)} WIB.</p>`
      + '<div class="dd-acts">'
      + (ADMIN ? '<button class="mini-btn" id="schedEdit" type="button">Ubah</button><button class="mini-btn" id="schedDel" type="button">Hapus</button>' : '')
      + (past ? '<span class="muted">Sesi ini sudah lewat.</span>'
              : `<button class="btn ghost small" id="remind" type="button">${on ? 'Pengingat aktif ✓' : 'Ingatkan saya'}</button>`)
      + `<a class="btn small" href="${box.dataset.href}">${past ? 'Tonton rekaman' : 'Buka live'}</a></div>`;
    if (ADMIN) {
      $('#schedEdit').addEventListener('click', () => editSchedule(ev));
      $('#schedDel').addEventListener('click', deleteSchedule);
    }
    if (past) return;
    $('#remind').addEventListener('click', async e => {
      e.target.disabled = true;
      const r = await api('todo.php', 'remind', { date: iso(sel) });
      toast(r.message);
      if (r.ok) reminders = r.reminders;
      drawDetail();
    });
  };
  const pickDay = d => { sel = new Date(view.getFullYear(), view.getMonth(), d); drawCal(); };
  $('#days').addEventListener('click', e => { const b = e.target.closest('[data-d]'); if (b) pickDay(+b.dataset.d); });
  $('#liveList').addEventListener('click', e => { const b = e.target.closest('[data-d]'); if (b) pickDay(+b.dataset.d); });
  $('#dayDetail').addEventListener('click', e => {
    const href = e.currentTarget.dataset.href;
    if (href && !e.target.closest('button, a')) location.href = href;
  });
  const shift = n => { view = new Date(view.getFullYear(), view.getMonth() + n, 1); sel = new Date(view.getFullYear(), view.getMonth(), view.getMonth() === today.getMonth() && view.getFullYear() === today.getFullYear() ? today.getDate() : 1); drawCal(); };
  $('#prevM').addEventListener('click', () => shift(-1));
  $('#nextM').addEventListener('click', () => shift(1));
  $('#viewToggle').addEventListener('click', e => { weekly = !weekly; e.target.textContent = weekly ? 'Bulanan' : 'Mingguan'; drawCal(); });
  drawCal();
};

/* ---------- Live Teaching: satu video + komentar (live.php, api/live.php) ---------- */
pages.live = () => {
  const room = $('.live-room'), date = room.dataset.date, box = $('#lcList'), count = $('#lcCount');
  const POLL_MS = 5000;
  let lastId = 0, firstId = 0, first = true, busy = false, isAdmin = false, reasons = [];
  const time = ts => new Date(ts).toLocaleString('id-ID', { day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit' });

  const item = c => `<article class="lc${c.me ? ' mine' : ''}${c.hidden ? ' is-hidden' : ''}" data-cid="${c.id}">
      <span class="avatar">${esc(c.who[0].toUpperCase())}</span>
      <div><b>${esc(c.who)}${c.me ? ' (kamu)' : ''}</b> <time>${time(c.ts)}</time>
        <p>${esc(c.t)}</p>
        <span class="msg-acts">${c.me || isAdmin ? '<button type="button" data-act="del">hapus</button>' : ''}${c.me ? '' : '<button type="button" data-act="report">laporkan</button>'}${c.hidden ? '<span class="tag-hidden">Disembunyikan</span>' : ''}</span>
      </div></article>`;
  const poll = async () => {
    if (busy || document.hidden) return;
    busy = true;
    const r = await api('live.php', 'list', { date, after: lastId, from: firstId });
    busy = false;
    if (!r.ok) return;
    isAdmin = r.admin; reasons = r.reasons;
    count.textContent = r.total ? `${r.total} komentar` : '';
    if (r.alive) { const keep = new Set(r.alive); $$('.lc[data-cid]', box).forEach(el => { if (!keep.has(+el.dataset.cid)) el.remove(); }); }
    if (first) { box.innerHTML = r.comments.length ? '' : '<p class="empty" id="lcEmpty">Belum ada komentar. Jadi yang pertama!</p>'; first = false; }
    if (!firstId && r.comments.length) firstId = r.comments[0].id;
    if (!r.comments.length) return;
    const nearBottom = box.scrollHeight - box.scrollTop - box.clientHeight < 80;
    const empty = $('#lcEmpty'); empty && empty.remove();
    box.insertAdjacentHTML('beforeend', r.comments.map(item).join(''));
    lastId = r.comments[r.comments.length - 1].id;
    if (nearBottom || r.comments.some(c => c.me)) box.scrollTop = box.scrollHeight;
  };

  // Komentar hanya dimuat kalau terbuka (Premium Expert / admin); selain itu panelnya terkunci
  if (box) {
    $('#lcForm').addEventListener('submit', async e => {
      e.preventDefault();
      const inp = $('#lcText'), v = inp.value.trim(); if (!v) return;
      inp.value = '';
      const r = await api('live.php', 'send', { date, text: v });
      if (!r.ok) { inp.value = v; toast(r.message); return; }
      poll();
    });
    box.addEventListener('click', async e => {
      const b = e.target.closest('[data-act]'); if (!b) return;
      const id = +b.closest('[data-cid]').dataset.cid;
      if (b.dataset.act === 'report') { reportDialog(reasons, reason => api('live.php', 'report', { id, reason })); return; }
      if (await confirmDialog('Hapus komentar?', 'Komentar ini akan dihapus untuk semua orang.', 'Hapus')) {
        const r = await api('live.php', 'delete', { id });
        toast(r.message);
        if (r.ok) { const el = $(`.lc[data-cid="${id}"]`, box); el && el.remove(); }
      }
    });
    document.addEventListener('visibilitychange', () => { if (!document.hidden) poll(); });
    poll();
    setInterval(poll, POLL_MS);
  }

  // Pemutar + progres menonton (Premium Expert). Waktu tonton dijumlahkan dari pemutaran yang berurutan,
  // dilaporkan tiap 10 detik; server tetap membatasi kenaikan sesuai waktu yang benar-benar berlalu.
  const scr = $('#liveScreen'), wbox = $('.live-watch');
  if (scr && wbox && scr.dataset.mode !== 'none') {
    let pct = +wbox.dataset.pct, dur = 0, watched = 0, last = null, sending = false;
    const setDur = d => { if (d > 0 && !dur) { dur = d; watched = pct / 100 * dur; } };
    setDur(+scr.dataset.dur);
    const paint = () => { $('#lwFill').style.width = pct + '%'; $('#lwPct').textContent = pct + '%'; };
    const tick = (t, playing) => {
      if (playing && last !== null && t > last && t - last < 3) watched = Math.min(dur || Infinity, watched + (t - last));
      last = t;
    };
    const report = async (keepalive = false) => {
      if (!dur || sending) return;
      const want = Math.min(100, Math.floor(watched / dur * 100 + (watched >= dur - 1 ? 100 : 0)));
      if (want <= pct) return;
      sending = true;
      const r = await api('live.php', 'progress', { date, pct: want, dur: Math.round(dur) }, { keepalive });
      sending = false;
      if (!r.ok) return;
      pct = r.watch.pct; paint();
      if (r.xp) { $('#lwNote').textContent = `✓ Selesai · +${r.xp} XP didapat`; toast(`Live selesai ditonton! +${r.xp} XP`); }
    };
    setInterval(report, 10000);
    window.addEventListener('pagehide', () => report(true));

    if (scr.dataset.mode === 'file') {
      const v = $('#liveVid');
      v.addEventListener('loadedmetadata', () => { if (isFinite(v.duration)) setDur(v.duration); });
      v.addEventListener('timeupdate', () => tick(v.currentTime, !v.paused));
      v.addEventListener('seeking', () => { last = null; });
      v.addEventListener('pause', () => report());
      v.addEventListener('ended', () => { watched = Math.max(watched, dur * pct / 100); report(); });
    } else {
      loadYT(() => {
        let timer;
        const p = new YT.Player('ytPlayer', {
          videoId: scr.dataset.yt, width: '100%', height: '100%', host: 'https://www.youtube-nocookie.com',
          playerVars: { rel: 0, modestbranding: 1, playsinline: 1 },
          events: {
            onReady: () => setDur(p.getDuration()),
            onStateChange: e => {
              clearInterval(timer);
              if (e.data === YT.PlayerState.PLAYING) {
                setDur(p.getDuration());
                timer = setInterval(() => tick(p.getCurrentTime(), true), 1000);
              } else { last = null; report(); }
            },
          },
        });
      });
    }
  }

  // Admin: video sesi ini lewat upload file atau link YouTube, plus PDF materi sesi
  const adm = $('#liveAdmin');
  if (!adm) return;
  const reload = r => { toast(r.message); if (r.ok) setTimeout(() => location.reload(), 600); };
  $$('[data-ltab]', adm).forEach(b => b.addEventListener('click', () => {
    $$('[data-ltab]', adm).forEach(x => x.classList.toggle('on', x === b));
    $$('[data-lpane]', adm).forEach(p => { p.hidden = p.dataset.lpane !== b.dataset.ltab; });
  }));
  $('#liveVideoForm').addEventListener('submit', async e => {
    e.preventDefault();
    const url = $('#liveUrl').value.trim(), m = url.match(YT_RE), btn = $('button', e.target);
    if (!m) { toast('Link YouTube tidak dikenali. Contoh: https://youtu.be/xxxxxxxxxxx'); return; }
    btn.disabled = true; toast('Mengecek video YouTube…');
    const duration = await ytDurationOf(m[1]); // untuk membatasi progres menonton
    btn.disabled = false;
    reload(await api('live.php', 'set_video', { date, url, duration }));
  });
  const pdfRm = $('#livePdfRemove');
  pdfRm && pdfRm.addEventListener('click', async () => {
    if (await confirmDialog('Hapus PDF?', 'PDF materi sesi ini dihapus dari server.', 'Hapus')) reload(await api('live.php', 'pdf_remove', { date }));
  });
  const rm = $('#liveVideoRemove');
  rm && rm.addEventListener('click', async () => {
    if (await confirmDialog('Hapus video?', 'Video dilepas dari sesi ini. File upload ikut dihapus dari server.', 'Hapus')) reload(await api('live.php', 'set_video', { date, url: '' }));
  });

  // Upload per potongan (Cloudflare membatasi 100 MB per request), sama seperti video materi
  const prog = $('#liveProg'), fill = $('#liveFill'), ptext = $('#liveProgText'), pick = $('#liveFile'), maxMb = +adm.dataset.maxMb;
  let current = null, cancelled = false;
  const sendChunk = (upload, offset, blob) => fetch(`api/upload.php?action=chunk&upload=${upload}&offset=${offset}`, {
    method: 'POST', credentials: 'same-origin',
    headers: { 'Content-Type': 'application/octet-stream', 'X-CSRF-Token': BJ.csrf }, body: blob,
  }).then(r => r.json()).catch(() => ({ ok: false, message: 'Koneksi terputus.' }));
  const resetPick = () => { prog.hidden = true; pick.nextElementSibling.textContent = 'Pilih file video…'; };
  pick.addEventListener('change', async e => {
    const file = e.target.files[0]; e.target.value = '';
    if (!file) return;
    if (!/\.(mp4|webm)$/i.test(file.name)) { toast('Format video harus MP4 atau WebM.'); return; }
    if (file.size > maxMb * 1048576) { toast(`Ukuran video maksimal ${maxMb} MB.`); return; }
    pick.nextElementSibling.textContent = 'Membaca durasi video…';
    const duration = await fileDurationOf(file);
    const s = await api('upload.php', 'start', { kind: 'live', live: date, size: file.size, name: file.name });
    if (!s.ok) { toast(s.message); return; }
    current = s.upload; cancelled = false; prog.hidden = false;
    pick.nextElementSibling.textContent = file.name;
    let offset = 0;
    while (offset < file.size) {
      if (cancelled) return;
      const blob = file.slice(offset, offset + s.chunk);
      let r, tries = 0;
      do { r = await sendChunk(current, offset, blob); } while (!r.ok && ++tries < 3 && !cancelled);
      if (cancelled) return;
      if (!r.ok) { toast('Upload gagal: ' + r.message); resetPick(); await api('upload.php', 'cancel', { upload: current }); current = null; return; }
      offset = r.got;
      const p = Math.floor(offset / file.size * 100);
      fill.style.width = p + '%'; ptext.textContent = `${p}% · ${(offset / 1048576).toFixed(1)} / ${(file.size / 1048576).toFixed(1)} MB`;
    }
    ptext.textContent = 'Menyimpan…';
    const f = await api('upload.php', 'finish', { upload: current, duration });
    current = null;
    if (!f.ok) { toast(f.message); resetPick(); return; }
    reload(f);
  });
  $('#liveCancel').addEventListener('click', async () => {
    cancelled = true; resetPick();
    if (current) { await api('upload.php', 'cancel', { upload: current }); current = null; }
    toast('Upload dibatalkan.');
  });

  // PDF materi sesi: upload per potongan (kind 'livepdf'), progres ditampilkan di label tombol
  const pdfPick = $('#livePdf'), pdfMax = +adm.dataset.pdfMaxMb;
  pdfPick.addEventListener('change', async e => {
    const file = e.target.files[0], label = pdfPick.nextElementSibling; e.target.value = '';
    if (!file) return;
    if (!/\.pdf$/i.test(file.name)) { toast('File materi harus berformat PDF.'); return; }
    if (file.size > pdfMax * 1048576) { toast(`Ukuran PDF maksimal ${pdfMax} MB.`); return; }
    const s = await api('upload.php', 'start', { kind: 'livepdf', live: date, size: file.size, name: file.name });
    if (!s.ok) { toast(s.message); return; }
    let offset = 0;
    while (offset < file.size) {
      const blob = file.slice(offset, offset + s.chunk);
      let r, tries = 0;
      do { r = await sendChunk(s.upload, offset, blob); } while (!r.ok && ++tries < 3);
      if (!r.ok) { toast('Upload gagal: ' + r.message); label.textContent = 'Pilih file PDF…'; await api('upload.php', 'cancel', { upload: s.upload }); return; }
      offset = r.got;
      label.textContent = `Mengupload ${Math.floor(offset / file.size * 100)}%…`;
    }
    label.textContent = 'Menyimpan…';
    const f = await api('upload.php', 'finish', { upload: s.upload });
    if (!f.ok) { toast(f.message); label.textContent = 'Pilih file PDF…'; return; }
    reload(f);
  });
};

/* ---------- Sertifikat ---------- */
pages.sertifikat = () => {
  const issue = $('#certIssue');
  issue && issue.addEventListener('click', async () => {
    issue.disabled = true;
    const r = await api('certificate.php', 'issue');
    toast(r.message);
    if (r.ok) setTimeout(() => location.reload(), 700); else issue.disabled = false;
  });
  const pr = $('#certPrint');
  pr && pr.addEventListener('click', () => window.print());
  const cp = $('#certCopy');
  cp && cp.addEventListener('click', async () => {
    try { await navigator.clipboard.writeText(cp.dataset.url); toast('Link verifikasi disalin'); }
    catch (e) { toast(cp.dataset.url); }
  });
};

/* ---------- Pengaturan ---------- */
pages.pengaturan = () => {
  const inp = $('#usernameInput');
  let savedName = ME.name;
  inp.addEventListener('change', async () => {
    const v = inp.value.trim();
    if (v === savedName) return;
    const r = await api('account.php', 'update_name', { name: v });
    if (!r.ok) { inp.value = savedName; toast(r.message); return; }
    savedName = ME.name = r.name; inp.value = r.name;
    $('#userName').textContent = r.name; toast(r.message);
  });
  inp.addEventListener('keydown', e => { if (e.key === 'Enter') inp.blur(); });

  // @username (untuk chat pribadi & grup)
  const hin = $('#handleInput');
  let savedHandle = hin.value;
  hin.addEventListener('input', () => { hin.value = hin.value.toLowerCase().replace(/[^a-z0-9._]/g, ''); });
  hin.addEventListener('change', async () => {
    const v = hin.value.trim();
    if (v === savedHandle) return;
    const r = await api('account.php', 'update_username', { username: v });
    if (!r.ok) { hin.value = savedHandle; toast(r.message); return; }
    savedHandle = hin.value = r.username; toast(r.message);
  });
  hin.addEventListener('keydown', e => { if (e.key === 'Enter') hin.blur(); });

  const items = $$('.acc-item');
  items.forEach(it => {
    const btn = $('.acc-btn', it), body = $('.acc-body', it); if (!body) return;
    btn.addEventListener('click', () => {
      const open = body.hidden;
      items.forEach(o => { const b = $('.acc-body', o); if (b) { b.hidden = true; o.classList.remove('open'); $('.acc-btn', o).setAttribute('aria-expanded', 'false'); } });
      if (open) { body.hidden = false; it.classList.add('open'); btn.setAttribute('aria-expanded', 'true'); }
    });
  });

  $('#pwForm').addEventListener('submit', async e => {
    e.preventDefault();
    const form = e.target, btn = $('button[type=submit]', form), msg = $('#pwMsg');
    const o = $('#pwOld').value, n = $('#pwNew').value, n2 = $('#pwNew2').value;
    msg.className = 'form-msg';
    // Cek cepat di browser; validasi sebenarnya tetap di server.
    if (!o) { msg.textContent = 'Isi password lama.'; return; }
    if (n.length < 8) { msg.textContent = 'Password baru minimal 8 karakter.'; return; }
    if (n !== n2) { msg.textContent = 'Konfirmasi password tidak sama.'; return; }
    btn.disabled = true;
    const r = await api('account.php', 'change_password', { old: o, new: n, new2: n2 });
    btn.disabled = false;
    msg.textContent = r.message;
    if (r.ok) { form.reset(); msg.className = 'form-msg ok'; toast('Password diperbarui'); }
  });

  const paintLang = () => $$('#langSeg button').forEach(b => b.classList.toggle('on', b.dataset.lang === store.get('lang', 'id')));
  $$('#langSeg button').forEach(b => b.addEventListener('click', () => { store.set('lang', b.dataset.lang); applyLang(); paintLang(); toast(b.dataset.lang === 'id' ? 'Bahasa: Indonesia' : 'Language: English'); }));
  paintLang();

  $('#logoutBtn').addEventListener('click', () => {
    const m = openModal('<h3>Keluar dari akun?</h3><p>Kamu bisa masuk lagi kapan saja.</p><div class="row"><button class="btn ghost" data-close type="button">Batal</button><button class="btn" id="yes" type="button">Keluar</button></div>');
    $('#yes', m.el).addEventListener('click', () => { $('#logoutForm').submit(); });
  });
};

/* ---------- Jalankan ---------- */
// Login & daftar tidak memuat app.js; prosesnya sepenuhnya di PHP (login.php, register.php).
document.addEventListener('DOMContentLoaded', () => {
  const page = document.body.dataset.page;
  initDock();
  initHeader();
  if (pages[page]) pages[page]();
});
})();
