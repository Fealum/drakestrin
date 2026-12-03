import assert from 'node:assert/strict';
import { mkdir, readFile } from 'node:fs/promises';
import { join } from 'node:path';

const { chromium } = await import(process.env.PLAYWRIGHT_MODULE || 'playwright');
const fixture = JSON.parse(await readFile(new URL('../../storage/app/testing/composer-browser.json', import.meta.url)));
const company = JSON.parse(await readFile(new URL('../../storage/app/testing/company-browser.json', import.meta.url)));
const baseURL = new URL(process.env.BROWSER_BASE_URL || 'http://test-web:8001').origin;
const reference = process.argv.includes('--reference');
const output = join('/artifacts', reference ? 'presentation-before' : 'presentation-after');
const overflow = [];
const pages = {
    home: '/',
    article: '/encyclopedia/view/33',
    topics: `/board/filter/board:${fixture.board}`,
    thread: '/thread/view/2007',
    composer: `/thread/view/${fixture.thread}/2`,
    profile: `/user/character/${fixture.characters[0]}`,
    registration: '/register',
    company: `/company/view/${company.company}`,
    atlas: '/territory',
};

await mkdir(output, { recursive: true });
const browser = await chromium.launch({ executablePath: process.env.CHROMIUM_PATH, args: ['--no-sandbox'] });

async function open(page, url) {
    const response = await page.goto(url);
    assert.ok(response?.ok(), `${url} loads successfully`);
    if (url === '/territory' && reference) await page.locator('#territory_map [role="img"]').waitFor();
    assert.ok(await page.evaluate(() => document.styleSheets.length > 0), `${url} loads its stylesheets`);
    const bannerLoaded = await page.evaluate(async () => {
        document.querySelector('#site-brand a').textContent = 'Kaiserreich Drachenstein';
        const banner = document.querySelector('[data-banner]');
        if (banner) banner.dataset.banner = '1';
        // Use the same samples in both runs. The home page selects these at random.
        const word = document.querySelector('#index-word');
        if (word) {
            word.querySelector('a').textContent = 'lon';
            word.querySelector('p').textContent = 'Glückseligkeit, sf.';
            [...word.querySelectorAll('p')].slice(1).forEach(item => item.remove());
        }
        const article = document.querySelector('#index-article');
        if (article) {
            article.querySelector('h2 a').textContent = 'Verfassung des Kaiserreichs Drachenstein';
            article.querySelector('p').textContent = 'Präambel und Grundlagen des Kaiserreichs.';
        }
        await document.fonts.ready;
        const bannerUrl = getComputedStyle(document.getElementById('site-brand')).backgroundImage.match(/^url\("(.*)"\)$/)?.[1];
        if (!bannerUrl) return false;
        const image = new Image();
        image.src = bannerUrl;
        await image.decode();
        return true;
    });
    assert.ok(bannerLoaded, `${url} loads the banner image`);
}

async function pinBanner(context) {
    if (reference) {
        await context.route(/\/css\/_header[1-6]\.css$/, route => route.continue({
            url: new URL('/css/_header1.css', baseURL).href,
        }));
    }
}

async function login(page) {
    await open(page, '/');
    await page.locator('#userbar input[name="email"]').fill('composer-browser@example.test');
    await page.locator('#userbar input[name="password"]').fill('browser-test-only');
    await Promise.all([page.waitForNavigation(), page.locator('#userbar [type="submit"]').click()]);
    await page.locator('#notifypic').waitFor();
}

async function checkNavigation(page, signedIn, enhanced) {
    await page.setViewportSize({ width: 390, height: 900 });
    await open(page, '/');
    const main = page.getByRole('main');
    const skip = page.getByRole('link', { name: 'Zum Hauptinhalt' });
    await page.keyboard.press('Tab');
    assert.ok(await skip.evaluate(element => element === document.activeElement));
    await page.keyboard.press('Enter');
    assert.ok(await main.evaluate(element => element === document.activeElement));

    const trigger = page.getByRole(enhanced ? 'button' : 'link', { name: 'Hauptnavigation öffnen' });
    const nav = page.getByRole('navigation', { name: 'Hauptnavigation', includeHidden: true });
    await trigger.click();
    await nav.getByRole('link', { name: 'Kompendium' }).waitFor();
    if (enhanced) {
        assert.equal(await trigger.getAttribute('aria-expanded'), 'true');
        assert.ok(await nav.getByRole('link', { name: 'Kompendium' }).evaluate(element => element === document.activeElement));
        await page.keyboard.press('Escape');
        assert.ok(await trigger.evaluate(element => element === document.activeElement));
        assert.equal(await trigger.getAttribute('aria-expanded'), 'false');
    } else {
        await nav.getByRole('link', { name: 'Hauptnavigation schließen' }).click();
    }
    assert.ok(!await nav.isVisible());

    if (signedIn) {
        const accountTrigger = page.getByRole(enhanced ? 'button' : 'link', { name: 'Kontomenü öffnen' });
        await accountTrigger.click();
        const account = page.getByRole('complementary', { name: 'Konto und Online-Aktivität' });
        await account.getByRole('link', { name: 'Entwürfe' }).waitFor();
        if (enhanced) {
            await page.keyboard.press('Escape');
            assert.ok(await accountTrigger.evaluate(element => element === document.activeElement));
        } else {
            await account.getByRole('link', { name: 'Kontomenü schließen' }).click();
        }
        assert.ok(!await account.isVisible());
    } else {
        assert.equal(await page.getByLabel('E-Mail-Adresse', { exact: true }).getAttribute('name'), 'email');
        assert.equal(await page.getByLabel('Passwort', { exact: true }).getAttribute('name'), 'password');
    }
}

async function checkAlternateStyles(page) {
    await page.setViewportSize({ width: 1440, height: 900 });
    for (const [name, url] of Object.entries({ article: pages.article, topics: pages.topics })) {
        await open(page, url);
        const main = page.getByRole('main');
        const layout = main.locator(name === 'article' ? 'article' : '.forum-index');
        const html = await main.evaluate(element => element.outerHTML);
        const original = await layout.evaluate(element => {
            const style = getComputedStyle(element);
            return { color: style.color, font: style.fontFamily, display: style.display };
        });
        await page.evaluate(() => {
            for (const sheet of document.styleSheets) sheet.disabled = true;
        });
        assert.equal(await main.evaluate(element => element.outerHTML), html);
        await main.getByRole('heading', { level: 1 }).waitFor();
        assert.ok(await main.getByRole('link').count() > 0);

        await page.addStyleTag({ content: `
            body { margin: 0; color: #243f51; background: #e4ecf1; font: 1rem/1.6 system-ui; }
            [hidden], .skip-link:not(:focus), #sidebar, #nav-open, #nav-close, .visually-hidden { display: none; }
            .site-header ul, .breadcrumb { display: flex; flex-wrap: wrap; gap: 1rem; list-style: none; }
            .site-header, .site-footer { background: #243f51; padding: 1rem; color: #fff; }
            .site-header a, .site-footer a { color: inherit; }
            #site-brand, main { max-width: 70rem; margin-inline: auto; padding: 1rem; }
            .forum-index { display: flex; flex-direction: row-reverse; gap: 3rem; }
            .forum-index #filter { flex: 0 0 16rem; }
            .forum-index #threads { flex: 1; background: #fff; padding: 1rem; }
            .encyclopedia-article { display: flow-root; columns: 2; column-gap: 3rem; }
            img { max-inline-size: 100%; }
        ` });
        assert.equal(await main.evaluate(element => element.outerHTML), html);
        const alternate = await layout.evaluate(element => {
            const style = getComputedStyle(element);
            return { color: style.color, font: style.fontFamily, display: style.display };
        });
        for (const property of Object.keys(original)) assert.notEqual(alternate[property], original[property]);
        await page.screenshot({ path: join(output, `${name}-alternate.png`), animations: 'disabled' });
    }
}

async function checkCharacterList(page, enhanced) {
    await open(page, `/user/view/${fixture.user}`);
    const list = page.locator('#user_characters');
    const characters = list.locator('[data-character]');
    assert.equal(await characters.count(), fixture.characters.length);
    const seventh = characters.nth(6).getByRole('link').first();
    if (enhanced) {
        assert.ok(!await seventh.isVisible());
        await list.getByRole('button', { name: 'Weitere Charaktere anzeigen' }).click();
        assert.ok(await seventh.evaluate(element => element === document.activeElement));
    }
    assert.ok(await seventh.isVisible());
}

try {
    for (const signedIn of [false, true]) {
        const context = await browser.newContext({ baseURL, locale: 'de-DE', timezoneId: 'Europe/Berlin' });
        await pinBanner(context);
        const page = await context.newPage();
        page.on('requestfailed', request => {
            if (new URL(request.url()).origin === baseURL) console.warn(request.failure()?.errorText, request.url());
        });
        page.on('pageerror', error => console.error(error.message));
        if (signedIn) await login(page);
        for (const width of [1440, 768, 390, 320]) {
            await page.setViewportSize({ width, height: 900 });
            for (const [name, url] of Object.entries(pages)) {
                await open(page, url);
                if (!reference && name === 'atlas') await page.locator('[data-map-graphic] svg').waitFor();
                if (!reference) {
                    const dimensions = await page.evaluate(() => ({
                        document: document.documentElement.scrollWidth,
                        viewport: document.documentElement.clientWidth,
                    }));
                    if (dimensions.document > dimensions.viewport + 1) overflow.push({ name, width, signedIn, ...dimensions });
                }
                await page.screenshot({ path: join(output, `${name}-${signedIn ? 'member' : 'guest'}-${width}.png`), animations: 'disabled' });
            }
        }
        if (!reference) {
            await checkNavigation(page, signedIn, true);
            if (signedIn) await checkCharacterList(page, true);
        }
        await context.close();
    }
    if (!reference) {
        const context = await browser.newContext({ baseURL, javaScriptEnabled: false });
        await pinBanner(context);
        const page = await context.newPage();
        await checkNavigation(page, false, false);
        await login(page);
        await checkNavigation(page, true, false);
        await checkCharacterList(page, false);
        await open(page, pages.atlas);
        assert.ok(await page.locator('#territory_children a').first().isVisible());
        await context.close();

        const proof = await browser.newPage({ baseURL });
        await checkAlternateStyles(proof);
        assert.deepEqual(overflow, [], 'Pages fit within the viewport');
    }
    console.log(`Captured presentation screenshots in ${output}`);
} finally {
    await browser.close();
}
