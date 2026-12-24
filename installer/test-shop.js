// Installs the package in a real browser like a user would, then uses the shop.
//   node test-shop.js http://localhost/golbarg/ <screenshot directory>
// Environment: CHROME (path of the browser), CHROME_ARGS, DB_PASSWORD.
const fs = require('fs');
const path = require('path');
const { execSync } = require('child_process');
const puppeteer = require('puppeteer-core');

const [, , base, shots] = process.argv;
const admin = { email: 'owner@golbarg.test', password: 'Laleh7Sabalan42Baran' };
const wait = ms => new Promise(r => setTimeout(r, ms));
const problems = [];
let page, count = 0;

const shot = async name => {
  await page.screenshot({ path: path.join(shots, `${String(++count).padStart(2, '0')}-${name}.png`), fullPage: true });
  console.log(`ok  ${name}`);
};
const check = (ok, message) => { if (!ok) throw new Error(message); };
const text = () => page.evaluate(() => document.body.innerText);
const go = async url => {
  const answer = await page.goto(new URL(url, base).href, { waitUntil: 'networkidle2', timeout: 240000 });
  check(answer.status() === 200, `${url} answered ${answer.status()}: ${(await text()).slice(0, 600)}`);
  // PHP or Smarty errors that slipped into the page
  const leak = (await text()).match(/(Warning|Notice|Deprecated|Fatal error|Uncaught)\b.{0,20}:.{0,200}/);
  check(!leak, `${url} shows a PHP message: ${leak && leak[0]}`);
};
const clickAndLoad = async selector => {
  await Promise.all([page.waitForNavigation({ waitUntil: 'networkidle2', timeout: 240000 }), page.click(selector)]);
};
const link = selector => page.$eval(selector, a => a.href);

async function install() {
  // The shop itself sends a new visitor to the installer.
  await go('');
  check(page.url().includes('/install/'), `The shop did not open the installer but ${page.url()}`);
  check(await page.$eval('html', h => h.lang === 'fa' || h.dir === 'rtl' || document.body.dir === 'rtl') || /[آ-ی]/.test(await text()), 'The installer is not Persian');
  await shot('install-language');
  await clickAndLoad('#btNext');
  await page.click('#set_license');
  await shot('install-licence');
  await clickAndLoad('#btNext');
  if (await page.$('#infosShop') === null) {
    await shot('install-system');
    throw new Error(`The system check failed: ${(await text()).slice(0, 1500)}`);
  }
  check(await page.$eval('#infosShop', e => e.value) === 'گلبرگ', 'The shop name is not filled in');
  check(await page.$eval('#infosCountry', e => e.value) === 'ir', 'Iran is not selected');
  await page.type('#infosEmail', admin.email);
  await page.type('#infosPassword', admin.password);
  await page.type('#infosPasswordRepeat', admin.password);
  await shot('install-shop');
  await clickAndLoad('#btNext');
  check(await page.$('[name=install-fixtures]'), `The shop information was refused: ${(await text()).slice(0, 1500)}`);
  check(await page.$eval('[name=theme]:checked', e => e.value) === 'golbarg', 'The theme is not selected');
  await shot('install-content');
  await clickAndLoad('#btNext');
  if (process.env.DB_PASSWORD) await page.type('#dbPassword', process.env.DB_PASSWORD);
  if (process.env.DB_NAME) await page.$eval('#dbName', (e, v) => { e.value = v; }, process.env.DB_NAME);
  const testDatabase = async () => {
    await page.click('#btTestDB');
    await page.waitForSelector('#dbResultCheck.okBlock, #dbResultCheck.errorBlock', { visible: true, timeout: 60000 });
  };
  if (process.env.STOP_MYSQL) execSync('taskkill /F /IM mysqld.exe');
  await testDatabase();
  if (await page.$('#dbResultCheck.errorBlock') && process.platform === 'win32') {
    // MySQL of XAMPP can crash. test.ps1 starts it again, a user does it in the control panel. Then this step must work.
    console.log(`::notice title=MySQL stopped::${await page.$eval('#dbResultCheck', e => e.innerText.replace(/\s+/g, ' '))}`);
    await wait(25000);
    await page.evaluate(() => { document.querySelector('#dbResultCheck').className = ''; });
    await testDatabase();
  }
  await wait(700);
  await shot('install-database');
  check(await page.$('#dbResultCheck.okBlock'), `Database: ${await page.$eval('#dbResultCheck', e => e.innerText)}`);
  await clickAndLoad('#btNext');
  check(await page.$('#install_process_form'), `The database form was refused: ${(await text()).slice(0, 1500)}`);
  const started = Date.now();
  await page.waitForFunction(() => {
    const visible = s => { const e = document.querySelector(s); return e && getComputedStyle(e).display !== 'none'; };
    return visible('#error_process') || (visible('#install_process_success') && !visible('#install_process_form'));
  }, { timeout: 1500000, polling: 1000 });
  await wait(1000);
  await shot('install-finished');
  check(await page.$eval('#error_process', e => getComputedStyle(e).display === 'none' || !e.offsetParent), `Installation: ${await page.$eval('#error_process', e => e.innerText)}`);
  console.log(`::notice title=Installation time::${Math.round((Date.now() - started) / 1000)} s`);
}

async function shop() {
  await go('');
  check(page.url().startsWith(base) && !page.url().includes('install'), `Home is ${page.url()}`);
  const html = await page.content();
  check(/lang-rtl|dir="rtl"/.test(html), 'The home page is not right-to-left');
  check(html.includes('themes/golbarg/'), 'The theme is not active');
  check((await text()).includes('نرگس شیراز'), 'Sample products are missing');
  const broken = await page.$$eval('img', list => list.filter(i => i.complete && !i.naturalWidth && i.offsetParent).map(i => i.src));
  check(!broken.length, `Broken images: ${broken}`);
  check(await page.$$eval('.carousel-item', list => list.length) === 5, 'The five banners are missing');
  check(!html.includes(admin.email), "The owner's e-mail address is public");
  await shot('home');
  const banners = await page.$$eval('.carousel-item a', list => list.map(a => a.href));
  const sitemap = await link('.header .gb-contact__sitemap');
  const rose = await link('a[href*=rose-eucalyptus]');
  const product = await link('a[href*=shiraz-narcissus]');
  const category = await link('a[href*="-bouquets"]');

  for (const url of banners) await go(url);
  await go(sitemap);
  check((await text()).includes('باکس و سبد گل'), 'The sitemap is empty');
  await shot('sitemap');

  await go(rose);
  const picture = () => page.$eval('.product__images img', e => e.currentSrc || e.src);
  const before = await picture();
  await page.evaluate(() => [...document.querySelectorAll('.product-variant__color')].find(e => e.textContent.includes('قرمز')).querySelector('label').click());
  await page.waitForFunction(() => document.querySelector('.product-variant__selected').textContent.includes('قرمز'), { timeout: 60000 });
  await wait(1000);
  check(await picture() !== before, 'The photo does not change with the colour');
  await shot('product-colour');

  await go(category);
  await shot('category');
  await page.evaluate(() => [...document.querySelectorAll('#search-filters label')].find(e => e.textContent.includes('بنفش')).click());
  await page.waitForFunction(() => document.querySelectorAll('.product-miniature').length === 1, { timeout: 60000 });
  await wait(1000);
  check((await text()).includes('دسته‌گل لاله'), 'The colour filter does not find the purple tulips');
  await shot('category-colour');
  await go('');
  await page.type('.js-search-input, [name=s]', 'رز');
  await Promise.all([page.waitForNavigation({ waitUntil: 'networkidle2', timeout: 120000 }), page.keyboard.press('Enter')]);
  check((await text()).includes('باکس رز'), 'The search does not find roses');
  await shot('search');

  await go(product);
  await shot('product');
  await page.click('[data-button-action=add-to-cart]');
  await page.waitForSelector('#blockcart-modal.show', { timeout: 60000 });
  await wait(800);
  await shot('added-to-cart');
  await go('cart?action=show');
  check((await text()).includes('نرگس شیراز'), 'The cart is empty');
  await shot('cart');

  await go('login');
  const register = await page.$$eval('main a', list => list.map(a => decodeURI(a.href)).find(h => /registration|create_account|ثبت/.test(h)));
  await go(register);
  await page.evaluate(() => {
    const form = document.querySelector('#customer-form');
    const set = (name, value) => { const e = form.querySelector(`[name="${name}"]`); if (e) e.value = value; };
    set('firstname', 'سارا'); set('lastname', 'محمدی'); set('email', 'sara@example.com'); set('password', 'Golbarg!2931aZ');
    form.querySelectorAll('[type=checkbox][required]').forEach(e => { e.checked = true; });
  });
  await clickAndLoad('#customer-form [type=submit]');
  await go('my-account');
  check((await text()).includes('سارا'), 'Registration failed');
  await shot('account');

  await go('cart?action=show');
  await clickAndLoad('.cart-summary a.btn-primary, .checkout a.btn-primary');
  for (const [name, value] of Object.entries({ address1: 'خیابان امام خمینی، پلاک ۱۲', city: 'اردبیل', postcode: '56156-12345', phone: '09141234567' })) {
    await page.type(`[name=${name}]`, value);
  }
  await shot('checkout-address');
  await clickAndLoad('[name=confirm-addresses]');
  check((await text()).includes('روش ارسال'), 'The checkout steps have no titles');
  await shot('checkout-delivery');
  await clickAndLoad('[name=confirmDeliveryOption]');
  const options = await page.$$('[name=payment-option]');
  check(options.length > 0, 'No payment method');
  await options[0].click();
  await page.click('[name*=conditions_to_approve]');
  await wait(800);
  await shot('checkout-payment');
  await Promise.all([page.waitForNavigation({ waitUntil: 'networkidle2', timeout: 240000 }),
    page.evaluate(() => [...document.querySelectorAll('#payment-confirmation button')].find(e => e.offsetParent).click())]);
  check(decodeURI(page.url()).includes('order-confirmation') || (await text()).includes('سفارش شما تایید شد'), `The order was not placed: ${page.url()}`);
  await shot('order-confirmed');
}

async function backOffice() {
  await go('panel/');
  await shot('panel-login');
  await page.type('#email', admin.email);
  await page.type('#passwd', admin.password);
  // Version 8 logs in with JavaScript, version 9 with a form.
  await page.keyboard.press('Enter');
  await page.waitForSelector('.nav-bar, #nav-sidebar', { timeout: 240000 });
  await wait(3000);
  await shot('panel-dashboard');
  for (const name of ['orders', 'catalog/products', 'themes']) {
    const url = await page.$$eval('#nav-sidebar a, .nav-bar a', (list, n) => list.map(a => a.href).find(h => h.includes(`/${n}`)), name);
    check(url, `No menu entry for ${name}`);
    await go(url);
    await shot(`panel-${name.replace('/', '-')}`);
  }
  check((await text()).includes('گلبرگ'), 'The theme is not listed in the back office');
}

(async () => {
  fs.mkdirSync(shots, { recursive: true });
  const browser = await puppeteer.launch({
    executablePath: process.env.CHROME, headless: 'new',
    args: ['--no-sandbox', '--lang=en-US', ...(process.env.CHROME_ARGS || '').split(' ').filter(Boolean)],
    defaultViewport: { width: 1280, height: 860 }, protocolTimeout: 1600000,
  });
  page = await browser.newPage();
  await page.setExtraHTTPHeaders({ 'Accept-Language': 'en-US,en;q=0.9' }); // common in Iran too
  page.on('pageerror', e => problems.push(`${page.url().replace(base, '')}: ${String(e.message || e).split('\n')[0]}`));
  const pending = new Map();
  page.on('request', r => pending.set(r, Date.now()));
  for (const event of ['requestfinished', 'requestfailed']) page.on(event, r => pending.delete(r));
  page.on('response', r => { if (r.status() >= 500) problems.push(`${r.status()} ${r.url()}`); });
  try {
    if (!process.env.SKIP_INSTALL) await install();
    await shop();
    await backOffice();
    await page.setViewport({ width: 390, height: 844, isMobile: true, hasTouch: true });
    await go('');
    check(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth), 'The home page is wider than a phone');
    await shot('mobile-home');
  } catch (error) {
    await page.screenshot({ path: path.join(shots, 'failure.png') }).catch(() => {});
    console.error(`FAILED at ${page.url()}: ${error.message}`);
    console.error('Page: ' + await page.evaluate(() => {
      const button = document.querySelector('[name=confirm-addresses]');
      const box = button && button.getBoundingClientRect();
      const name = e => e && `${e.tagName}#${e.id}.${e.className} ${e.name || ''}`;
      return JSON.stringify({
        focus: name(document.activeElement), scroll: scrollY, height: innerHeight, box, disabled: button && button.disabled,
        there: box && name(document.elementFromPoint(box.x + box.width / 2, box.y + box.height / 2)),
        invalid: [...document.querySelectorAll('input:invalid, select:invalid')].map(e => `${e.name}=${e.value} ${e.validationMessage}`),
        fields: [...document.querySelectorAll('form input, form select')].filter(e => e.offsetParent).map(e => `${e.name}=${e.type === 'password' ? '' : e.value}`),
      });
    }).catch(String));
    for (const [r, since] of pending) console.error(`Still waiting after ${Math.round((Date.now() - since) / 1000)} s: ${r.method()} ${r.url()}`);
    process.exitCode = 1;
  }
  // The installer of version 8 asks for something it cannot answer before there are settings; harmless.
  const serious = problems.filter(p => /^\d/.test(p) && !p.includes('compile_templates'));
  if (serious.length && !process.exitCode) {
    console.error(`FAILED: server errors: ${[...new Set(serious)].join(' ')}`);
    process.exitCode = 1;
  }
  if (problems.length) console.log('Browser problems:\n' + [...new Set(problems)].join('\n'));
  await browser.close();
})();
