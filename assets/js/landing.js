/* Bijakun - landing page: rel semester, contoh soal, dan periode harga */
(() => {
  const $ = (s, r = document) => r.querySelector(s);
  const $$ = (s, r = document) => [...r.querySelectorAll(s)];

  /* ---------- Rel semester: penanda mengikuti bagian yang sedang dibaca ---------- */
  const ticks = $$('#rail li[data-week]');
  const weekEl = $('#railWeek'), nameEl = $('#railName');
  const sections = $$('[data-week]').filter(el => el.tagName === 'SECTION');
  const setWeek = (w, name) => {
    ticks.forEach(t => t.classList.toggle('done', +t.dataset.week <= w));
    const dot = $('#railDot');
    if (dot) dot.style.left = ((w - .5) / 16 * 100) + '%';
    weekEl.textContent = 'Minggu ' + w;
    nameEl.textContent = name;
  };
  if ('IntersectionObserver' in window && sections.length) {
    const seen = new Map();
    const io = new IntersectionObserver(entries => {
      entries.forEach(e => seen.set(e.target, e.isIntersecting ? e.intersectionRect.height : 0));
      // Bagian yang paling banyak terlihat menentukan minggu sekarang
      let best = null, h = 0;
      seen.forEach((v, el) => { if (v > h) { h = v; best = el; } });
      if (best) setWeek(+best.dataset.week, best.dataset.name);
    }, { threshold: [0, .15, .3, .5, .7, 1], rootMargin: '-100px 0px -30% 0px' });
    sections.forEach(s => io.observe(s));
  }
  setWeek(1, 'Mulai');

  /* ---------- Contoh soal ---------- */
  const quiz = $('#quiz');
  if (quiz) {
    const answer = +quiz.dataset.answer, opts = $$('.opt', quiz), box = $('#explain'), verdict = $('#verdict');
    opts.forEach(b => b.addEventListener('click', () => {
      const pick = +b.dataset.i, ok = pick === answer;
      opts.forEach(o => {
        o.disabled = true;
        if (+o.dataset.i === answer) o.classList.add('right');
        else if (o === b) o.classList.add('wrong');
      });
      verdict.textContent = ok ? 'Benar! Ini pembahasannya:' : 'Belum tepat. Ini pembahasannya:';
      verdict.className = 'verdict ' + (ok ? 'ok' : 'no');
      box.hidden = false;
      $('a', box).focus({ preventScroll: true });
    }));
    $('#retry').addEventListener('click', () => {
      opts.forEach(o => { o.disabled = false; o.classList.remove('right', 'wrong'); });
      box.hidden = true;
      opts[0].focus();
    });
  }

  /* ---------- Harga bulanan / tahunan (tahunan = bayar 10 bulan) ---------- */
  const fmt = n => n.toLocaleString('id-ID');
  $$('.switch button').forEach(b => b.addEventListener('click', () => {
    const months = +b.dataset.period;
    $$('.switch button').forEach(x => { x.classList.toggle('on', x === b); x.setAttribute('aria-pressed', x === b); });
    $$('.tier strong[data-base]').forEach(s => { s.textContent = fmt(+s.dataset.base * (months === 12 ? 10 : 1)); });
    $$('[data-per]').forEach(s => { s.textContent = months === 12 ? '/ tahun' : '/ bulan'; });
  }));
})();
