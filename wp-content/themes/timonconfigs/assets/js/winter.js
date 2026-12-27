/* Falling snow on one canvas above the page. It never receives clicks and stops when nobody can see it. */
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
  let sprite = null;
  let flakes = [];
  let width = 0;
  let height = 0;
  let frame = 0;
  let last = 0;

  const makeSprite = () => {
    const image = document.createElement('canvas');
    image.width = image.height = 32;
    const paint = image.getContext('2d');
    const glow = paint.createRadialGradient(16, 16, 0, 16, 16, 16);
    glow.addColorStop(0, 'rgba(255,255,255,1)');
    glow.addColorStop(.45, 'rgba(255,255,255,.85)');
    glow.addColorStop(1, 'rgba(255,255,255,0)');
    paint.fillStyle = glow;
    paint.fillRect(0, 0, 32, 32);
    return image;
  };

  // Depth links size, speed and opacity, so near flakes are larger, faster and brighter.
  const makeFlake = anywhere => {
    const depth = Math.random();
    return {
      x: Math.random() * width,
      y: anywhere ? Math.random() * height : -12,
      size: 2.4 + depth * 5.2,
      fall: 26 + depth * 52,
      alpha: .28 + depth * .55,
      sway: 8 + Math.random() * 20,
      pace: .35 + Math.random() * .7,
      phase: Math.random() * Math.PI * 2
    };
  };

  const resize = () => {
    if (!canvas) return;
    const ratio = Math.min(window.devicePixelRatio || 1, 2);
    width = canvas.clientWidth;
    height = canvas.clientHeight;
    canvas.width = Math.round(width * ratio);
    canvas.height = Math.round(height * ratio);
    context.setTransform(ratio, 0, 0, ratio, 0, 0);
    const count = Math.max(28, Math.min(130, Math.round(width * height / 11500)));
    while (flakes.length < count) flakes.push(makeFlake(true));
    flakes.length = count;
    flakes.forEach(flake => { flake.x %= width || 1; flake.y %= height || 1; });
  };

  const draw = now => {
    const step = Math.min((now - last) / 1000, .05);
    last = now;
    context.clearRect(0, 0, width, height);
    flakes.forEach((flake, index) => {
      flake.y += flake.fall * step;
      flake.phase += flake.pace * step;
      if (flake.y > height + 12) { flakes[index] = makeFlake(false); return; }
      context.globalAlpha = flake.alpha;
      context.drawImage(sprite, flake.x + Math.sin(flake.phase) * flake.sway - flake.size / 2, flake.y - flake.size / 2, flake.size, flake.size);
    });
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
      sprite = sprite || makeSprite();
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
