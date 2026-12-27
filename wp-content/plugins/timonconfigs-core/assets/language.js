/* Swaps English interface texts for the visitor's language while the page is being parsed. */
(() => {
  'use strict';
  const config = window.tcLanguage;
  if (!config || !config.files || /bot|crawl|spider|slurp|lighthouse/i.test(navigator.userAgent)) return;
  const STORE = 'tc_dictionary';
  const DAY = 86400;
  const ATTRIBUTES = ['placeholder', 'aria-label', 'title', 'alt'];
  const SKIP = 'script,style,noscript,textarea,code,pre,iframe,[translate="no"],[contenteditable="true"],.tc-legal-content';
  const root = document.documentElement;
  const supported = code => code === 'en' || Object.prototype.hasOwnProperty.call(config.files, code);
  const flat = text => text.replace(/\s+/g, ' ').trim();

  let strings = null;
  let patterns = [];
  const done = new WeakMap();

  const read = () => {
    const match = document.cookie.match(new RegExp(`(?:^|; )${config.cookie}=([a-z]{2})(?:;|$)`));
    return match && supported(match[1]) ? match[1] : '';
  };
  const save = (code, days) => {
    document.cookie = `${config.cookie}=${code}; path=${config.path}; max-age=${days * DAY}; samesite=lax${location.protocol === 'https:' ? '; secure' : ''}`;
  };

  const translate = text => {
    const key = flat(text);
    if (!key || !/[A-Za-z]/.test(key)) return null;
    let result = Object.prototype.hasOwnProperty.call(strings, key) ? strings[key] : null;
    if (result === null) {
      for (const [expression, replacement] of patterns) {
        const match = expression.exec(key);
        if (!match) continue;
        // A captured label such as a game or status is translated on its own when it is known.
        result = replacement.replace(/\$(\d)/g, (all, index) => {
          const part = match[index] || '';
          return Object.prototype.hasOwnProperty.call(strings, part) ? strings[part] : part;
        });
        break;
      }
    }
    return result === null ? null : text.match(/^\s*/)[0] + result + text.match(/\s*$/)[0];
  };

  const swapText = node => {
    const parent = node.parentElement;
    if (!parent || done.get(node) === node.nodeValue || parent.closest(SKIP)) return;
    const next = translate(node.nodeValue);
    if (next === null || next === node.nodeValue) return;
    // An option without a value attribute submits its text, which must stay unchanged.
    if (parent.tagName === 'OPTION' && !parent.hasAttribute('value')) parent.setAttribute('value', parent.value);
    done.set(node, next);
    node.nodeValue = next;
  };
  const swapAttribute = (element, name) => {
    const value = element.getAttribute(name);
    if (!value || element.closest(SKIP)) return;
    const seen = done.get(element) || {};
    if (seen[name] === value) return;
    const next = translate(value);
    if (next === null || next === value) return;
    seen[name] = next;
    done.set(element, seen);
    element.setAttribute(name, next);
  };
  const swapElement = element => {
    ATTRIBUTES.forEach(name => { if (element.hasAttribute(name)) swapAttribute(element, name); });
    if (element.tagName === 'INPUT' && /^(submit|button)$/.test(element.type) && !element.name) swapAttribute(element, 'value');
  };
  const swapTree = node => {
    if (node.nodeType === Node.TEXT_NODE) { swapText(node); return; }
    if (node.nodeType !== Node.ELEMENT_NODE) return;
    swapElement(node);
    const walker = document.createTreeWalker(node, NodeFilter.SHOW_TEXT | NodeFilter.SHOW_ELEMENT);
    while (walker.nextNode()) {
      if (walker.currentNode.nodeType === Node.TEXT_NODE) swapText(walker.currentNode); else swapElement(walker.currentNode);
    }
  };

  const apply = (code, data) => {
    strings = data.strings;
    patterns = (data.patterns || []).map(([expression, replacement]) => [new RegExp(expression), replacement]);
    root.lang = code;
    swapTree(root);
    new MutationObserver(records => records.forEach(record => {
      if (record.type === 'characterData') swapText(record.target);
      else if (record.type === 'attributes') swapAttribute(record.target, record.attributeName);
      else record.addedNodes.forEach(swapTree);
    })).observe(root, { childList: true, subtree: true, characterData: true, attributes: true, attributeFilter: ATTRIBUTES });
  };

  const load = code => {
    if (code === 'en') return;
    const url = config.files[code];
    let cached = null;
    try { cached = JSON.parse(localStorage.getItem(STORE)); } catch (error) { /* Storage is optional. */ }
    if (cached && cached.url === url && cached.data && cached.data.strings) { apply(code, cached.data); return; }
    fetch(url, { credentials: 'omit' }).then(response => response.ok ? response.json() : Promise.reject(new Error(response.status))).then(data => {
      try { localStorage.setItem(STORE, JSON.stringify({ url, data })); } catch (error) { /* Storage is optional. */ }
      apply(code, data);
    }).catch(() => { /* The page stays in English. */ });
  };

  const fromBrowser = () => (navigator.languages || [navigator.language || '']).map(entry => entry.slice(0, 2).toLowerCase()).find(supported) || 'en';
  const suggest = () => {
    const control = 'AbortController' in window ? new AbortController() : null;
    const timer = control && setTimeout(() => control.abort(), 4000);
    const separator = config.endpoint.includes('?') ? '&' : '?';
    return fetch(`${config.endpoint}${separator}t=${Date.now()}`, { credentials: 'omit', cache: 'no-store', signal: control ? control.signal : undefined })
      .then(response => response.ok ? response.json() : Promise.reject(new Error(response.status)))
      .then(data => supported(data.language) ? data.language : 'en')
      .catch(fromBrowser)
      .finally(() => clearTimeout(timer));
  };

  const showSwitcher = code => {
    const bind = () => document.querySelectorAll('[data-language-switcher]').forEach(wrapper => {
      const select = wrapper.querySelector('[data-language-select]');
      if (!select) return;
      select.querySelectorAll('option').forEach(option => { if (!supported(option.value)) option.remove(); });
      select.value = code;
      wrapper.hidden = false;
      select.addEventListener('change', () => { save(select.value, 365); location.reload(); });
    });
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', bind); else bind();
  };

  const known = read();
  if (known) { load(known); showSwitcher(known); return; }
  suggest().then(suggested => {
    // A choice made in another tab while the answer was on its way wins.
    const code = read() || suggested;
    if (!read()) save(code, 30);
    load(code);
    showSwitcher(code);
  });
})();
