/* The slow, fine snow of majewskitomasz.pl on one canvas above the page. It never receives clicks and stops when nobody can see it. */
(() => {
  'use strict';
  const KEY = 'tc_snow';
  const reduced = window.matchMedia ? window.matchMedia('(prefers-reduced-motion: reduce)') : null;
  const toggles = document.querySelectorAll('[data-snow-toggle]');
  const remember = value => { try { localStorage.setItem(KEY, value); } catch (error) { /* Private mode: applies to this page only. */ } };
  const stored = () => { try { return localStorage.getItem(KEY); } catch (error) { return null; } };

  let wanted = stored() !== 'off';
  let canvas = null;
  let context = null;
  let flakes = [];
  let width = 0;
  let height = 0;
  let frame = 0;
  let last = 0;

  // Per screen: 80 dots, or 45 on a phone. Speeds are in pixels per second.
  const MARGIN = 5;
  const makeFlake = () => ({
    x: Math.random(),
    y: Math.random(),
    radius: .35 + Math.random() * 1.15,
    drift: (Math.random() - .5) * 10.8,
    fall: 1.8 + Math.random() * 7.2
  });
  const wrap = (value, size) => ((value % size) + size) % size;

  const resize = () => {
    if (!canvas) return;
    const ratio = Math.min(window.devicePixelRatio || 1, 2);
    width = canvas.clientWidth;
    height = canvas.clientHeight;
    canvas.width = Math.round(width * ratio);
    canvas.height = Math.round(height * ratio);
    context.setTransform(ratio, 0, 0, ratio, 0, 0);
    const count = width < 768 ? 45 : 80;
    while (flakes.length < count) flakes.push(makeFlake());
    flakes.length = count;
  };

  const draw = now => {
    const step = Math.min((now - last) / 1000, .05);
    last = now;
    context.clearRect(0, 0, width, height);
    context.fillStyle = 'rgba(255,255,255,.88)';
    context.beginPath();
    const across = width + MARGIN * 2;
    const down = height + MARGIN * 2;
    flakes.forEach(flake => {
      flake.x = wrap(flake.x + flake.drift * step / across, 1);
      flake.y = wrap(flake.y + flake.fall * step / down, 1);
      // Flakes belong to the page, so they move with it while the visitor scrolls.
      const x = flake.x * across - MARGIN;
      const y = wrap(flake.y * down - window.scrollY, down) - MARGIN;
      context.moveTo(x + flake.radius, y);
      context.arc(x, y, flake.radius, 0, Math.PI * 2);
    });
    context.fill();
    frame = requestAnimationFrame(draw);
  };

  const allowed = () => !(reduced && reduced.matches);
  const update = () => {
    const show = wanted && allowed();
    if (show && !canvas) {
      canvas = document.createElement('canvas');
      canvas.className = 'tc-snow';
      canvas.setAttribute('aria-hidden', 'true');
      context = canvas.getContext('2d');
      if (!context) { canvas = null; return; }
      document.body.append(canvas);
      resize();
    }
    if (!show && canvas) { canvas.remove(); canvas = null; context = null; }
    cancelAnimationFrame(frame);
    if (canvas && !document.hidden) { last = performance.now(); frame = requestAnimationFrame(draw); }
    toggles.forEach(button => {
      button.hidden = !allowed();
      button.setAttribute('aria-pressed', String(wanted));
      const label = button.querySelector('[data-snow-label]');
      if (label) label.textContent = wanted ? 'Turn snow off' : 'Turn snow on';
    });
  };

  toggles.forEach(button => button.addEventListener('click', () => { wanted = !wanted; remember(wanted ? 'on' : 'off'); update(); }));
  document.addEventListener('visibilitychange', update);
  window.addEventListener('resize', resize, { passive: true });
  if (reduced && reduced.addEventListener) reduced.addEventListener('change', update);
  update();
})();
