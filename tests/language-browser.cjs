/* Runs assets/language.js with the real Polish and German dictionaries on a static page. No WordPress or network. */
const assert = require('assert');
const fs = require('fs');
const path = require('path');
const { chromium } = require('playwright');

const plugin = path.join(__dirname, '../wp-content/plugins/timonconfigs-core');
const read = file => fs.readFileSync(path.join(plugin, file), 'utf8');
const origin = 'https://language.test';
const page = () => `<!doctype html><html lang="en-US"><head><title>Pricing | TimonConfigs</title><script>window.tcLanguage=${JSON.stringify({ cookie: 'tc_lang', path: '/', endpoint: `${origin}/none`, codes: ['en', 'pl', 'de'], files: { pl: `${origin}/pl.json`, de: `${origin}/de.json` } })};</script><script>${read('assets/language.js')}</script></head><body>
<header><a class="tc-brand"><strong class="tc-brand__name">Timon<span>Configs</span></strong></a><nav><a href="#">Configs</a></nav></header>
<main><section class="tc-page-hero tc-page-hero--legal"><div class="tc-shell"><h1>Privacy Policy</h1><p id="updated">Last updated: December 27, 2026</p></div></section><div class="tc-legal-content"><p>Pricing</p></div>
<p id="sentence">Start with the <a href="#">Apex Legends collection</a> or browse <a href="#">XIM Matrix configurations</a>. Never share passwords, payment details or private download links in public channels.</p>
<p id="date">27 Dec 2026, 19:15 GMT+0000</p><button id="file">Download TXT FILE</button><a id="login" aria-label="Log in: Rust V2">Log in</a>
<select id="country" class="country_to_state"><option value="US">United States (US)</option><option value="GE">Georgia</option></select><select id="state"><option value="GA">Georgia</option></select><span id="chosen">United States (US)</span></main></body></html>`;

(async () => {
  const browser = await chromium.launch();
  let checks = 0;
  const same = (actual, expected, message) => { assert.strictEqual(actual, expected, message); ++checks; };
  const open = async code => {
    const context = await browser.newContext();
    await context.addCookies([{ name: 'tc_lang', value: code, url: origin }]);
    const tab = await context.newPage();
    const errors = [];
    tab.on('pageerror', error => errors.push(error.message));
    await context.route('**/*', route => {
      const name = new URL(route.request().url()).pathname;
      if (name === '/') return route.fulfill({ contentType: 'text/html; charset=utf-8', body: page() });
      if (/^\/(pl|de)\.json$/.test(name)) return route.fulfill({ contentType: 'application/json', body: read(`data/language${name}`) });
      return route.fulfill({ status: 404, body: '' });
    });
    await tab.goto(`${origin}/`);
    await tab.waitForFunction(() => /^(pl|de)$/.test(document.documentElement.lang) && document.querySelector('.tc-legal-content').lang === 'en', null, { timeout: 8000 });
    assert.deepStrictEqual(errors, []);
    const text = selector => tab.locator(selector).evaluate(element => element.textContent.replace(/\s+/g, ' ').trim());
    return { tab, text };
  };
  try {
    const pl = await open('pl');
    same(await pl.text('#sentence'), 'Zacznij od kolekcji Apex Legends albo przejrzyj konfiguracje XIM Matrix. Nigdy nie podawaj haseł, danych płatniczych ani prywatnych linków do pobrania na kanałach publicznych.', 'A sentence with links reads as one sentence.');
    same(await pl.text('.tc-brand__name'), 'TimonConfigs', 'The logo keeps its name.');
    same(await pl.text('nav a'), 'Konfiguracje', 'The menu label changes.');
    same(await pl.text('#date'), '27 gru 2026, 19:15 GMT+0000', 'A date and time.');
    same(await pl.text('#updated'), 'Ostatnia aktualizacja: 27 grudnia 2026', 'A date inside a label.');
    same(await pl.text('#file'), 'Pobierz plik TXT', 'A download button.');
    same(await pl.tab.getAttribute('#login', 'aria-label'), 'Zaloguj się: Rust V2', 'A label for screen readers.');
    same(await pl.tab.title(), 'Polityka prywatności | TimonConfigs', 'The tab title follows the heading.');
    same(await pl.text('.tc-legal-content'), 'Pricing', 'Legal documents stay in their original language.');
    same(await pl.text('.tc-page-hero .tc-lead'), 'Ten dokument jest dostępny tylko w języku angielskim.', 'A note explains the English document.');
    same(await pl.text('#country option[value=GE]'), 'Gruzja', 'Country names.');
    same(await pl.text('#state option'), 'Georgia', 'A US state is not a country.');
    same(await pl.text('#chosen'), 'Stany Zjednoczone', 'The styled dropdown repeats the country name.');
    const de = await open('de');
    same(await de.text('#sentence'), 'Beginne mit der Apex-Legends-Sammlung oder sieh dir Configs für XIM Matrix an. Teile nie Passwörter, Zahlungsdaten oder private Download-Links in öffentlichen Kanälen.', 'German keeps the space before a separated verb part.');
    same(await de.text('#file'), 'TXT-Datei herunterladen', 'A captured value can move inside the sentence.');
    console.log(`Language script: ${checks} checks passed.`);
  } finally {
    await browser.close();
  }
})().catch(error => { console.error(error); process.exit(1); });
