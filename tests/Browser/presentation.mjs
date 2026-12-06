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
        const siteName = document.querySelector('.site-brand-name') ?? document.querySelector('#site-brand a');
        siteName.textContent = 'Kaiserreich Drachenstein';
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
            article.querySelector('a').textContent = 'Verfassung des Kaiserreichs Drachenstein';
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

async function checkAccountMenu(page, enhanced, width) {
    const trigger = page.getByRole(enhanced ? 'button' : 'link', { name: 'Kontomenü öffnen' });
    await trigger.click();
    const account = page.getByRole('complementary', { name: 'Konto und Online-Aktivität' });
    const navigation = account.getByRole('navigation', { name: 'Kontonavigation' });
    await navigation.waitFor();
    const links = navigation.getByRole('link');
    const labels = [
        'Konversationen', 'Abonnements', 'Entwürfe', 'Einstellungen', 'Profil', 'Abmelden',
    ];
    assert.equal(await links.count(), labels.length);
    const row = await links.first().boundingBox();
    for (const label of labels) {
        const link = navigation.getByRole('link', { name: label, exact: true });
        assert.equal(await link.getAttribute('title'), label);
        const item = await link.evaluate(element => {
            const icon = element.querySelector('.fa');
            const text = element.querySelector('.visually-hidden');
            const { top, width, height } = element.getBoundingClientRect();
            return { top, width, height, glyph: getComputedStyle(icon, '::before').content, clip: getComputedStyle(text).clipPath };
        });
        assert.ok(Math.abs(item.top - row.y) <= 1, `all account icons are on one row at ${width}px`);
        assert.ok(item.width >= 24 && item.height >= 24 && item.height <= 32, 'the link has a compact target of at least 24px');
        assert.ok(item.glyph && item.glyph !== 'none' && item.glyph !== 'normal', `the icon for ${label} renders`);
        assert.notEqual(item.clip, 'none', `the accessible label for ${label} is visually hidden`);
    }
    if (enhanced) {
        await account.screenshot({ path: join(output, `account-menu-${width}.png`), animations: 'disabled' });
        await page.keyboard.press('Escape');
        assert.ok(await trigger.evaluate(element => element === document.activeElement));
    } else {
        await account.getByRole('link', { name: 'Kontomenü schließen' }).click();
    }
    assert.ok(!await account.isVisible());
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
        await checkAccountMenu(page, enhanced, 390);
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

async function checkPageGrid(page, name, width) {
    const readingSelector = { article: '.encyclopedia-article', thread: '.forum-post > .postcontent' }[name];
    const geometry = await page.evaluate(readingSelector => {
        const main = document.querySelector('main').getBoundingClientRect();
        const padding = parseFloat(getComputedStyle(document.querySelector('main')).paddingInlineStart);
        const bounds = selector => {
            const element = document.querySelector(selector);
            if (!element?.getClientRects().length) return null;
            const { left, right, top, bottom, width } = element.getBoundingClientRect();
            return { left, right, top, bottom, width, maxWidth: parseFloat(getComputedStyle(element).maxInlineSize) };
        };
        return {
            start: main.left + padding,
            width: main.width - 2 * padding,
            title: bounds('#page-title'),
            welcomeCopy: bounds('.index-welcome-copy'),
            brand: bounds('#site-brand > a'),
            navigation: bounds('#nav > ul'),
            account: bounds('#userbar'),
            reading: readingSelector ? bounds(readingSelector) : null,
            postHeader: bounds('.forum-post:first-of-type > .postuser'),
            portrait: bounds('.forum-post:first-of-type > img'),
            filter: bounds('.forum-index > #filter'),
            topics: bounds('.forum-index > #threads'),
        };
    }, readingSelector);
    const aligned = (actual, expected, message) => assert.ok(Math.abs(actual - expected) <= 1, `${name} at ${width}px: ${message}`);

    aligned(geometry.title.left, geometry.welcomeCopy?.left ?? geometry.start, 'the page title starts at the edge of its content column');
    aligned(geometry.brand.left, geometry.start, 'the banner link starts at the content edge');
    if (geometry.navigation) {
        aligned(geometry.navigation.left, geometry.start, 'the desktop navigation starts at the content edge');
        assert.ok(geometry.navigation.right <= geometry.account.left + 1, `${name} at ${width}px: navigation and account controls fit side by side`);
    }
    if (readingSelector) {
        let readingStart = geometry.start;
        if (name === 'thread') {
            assert.ok(geometry.portrait, 'the reference thread has a portrait in its first post');
            if (width > 768) {
                readingStart = geometry.postHeader.left;
                assert.ok(geometry.portrait.right < readingStart && geometry.portrait.bottom > geometry.reading.top,
                    `thread at ${width}px: the portrait sits beside the start of the post text`);
            } else {
                assert.ok(geometry.portrait.bottom <= geometry.reading.top + 1,
                    `thread at ${width}px: the text starts below the portrait`);
            }
        }
        aligned(geometry.reading.left, readingStart, 'the reading column starts at its intended edge');
        assert.ok(Number.isFinite(geometry.reading.maxWidth));
        const availableWidth = geometry.start + geometry.width - readingStart;
        aligned(geometry.reading.width, Math.min(availableWidth, geometry.reading.maxWidth), 'the reading column fits the text measure and the viewport');
        if (width === 1440) assert.ok(geometry.reading.width < geometry.width);
    }
    if (name === 'topics') {
        aligned(geometry.filter.left, geometry.start, 'the filter starts at the content edge');
        if (width === 1440) {
            aligned(geometry.topics.width, 2 * geometry.filter.width, 'the topics take two thirds of the available track width');
            assert.ok(geometry.topics.left > geometry.filter.right, 'the forum columns have a gap');
        } else {
            aligned(geometry.topics.left, geometry.start, 'the columns stack on narrow viewports');
        }
    }
}

async function checkTypography() {
    let desktop;
    for (const [width, height, scale] of [[1440, 900, 1], [390, 900, 1], [720, 450, 2], [480, 300, 3]]) {
        // A smaller CSS viewport and larger device pixels reproduce the layout effects of desktop zoom.
        const page = await browser.newPage({ baseURL, viewport: { width, height }, deviceScaleFactor: scale });
        await open(page, pages.article);
        const headings = await page.evaluate(() => ['.site-brand-name', '#page-title'].map(selector => {
            const heading = document.querySelector(selector);
            const frame = heading.getBoundingClientRect();
            const range = document.createRange();
            range.selectNodeContents(heading);
            const { left, right, top, bottom } = range.getBoundingClientRect();
            return {
                cssSize: parseFloat(getComputedStyle(heading).fontSize),
                horizontalFit: left >= frame.left - 1 && right <= frame.right + 1,
                bannerFit: selector !== '.site-brand-name' || (top >= 0 && bottom <= heading.closest('a').getBoundingClientRect().bottom + 1),
            };
        }));
        if (width === 1440) desktop = headings;
        for (const [index, heading] of headings.entries()) {
            assert.ok(heading.horizontalFit && heading.bannerFit, `heading ${index} fits at ${width}px and ${scale}× scale`);
            if (width === 390) assert.ok(heading.cssSize < desktop[index].cssSize, `heading ${index} scales on narrow screens`);
            if (scale === 2) assert.ok(heading.cssSize * scale > desktop[index].cssSize, `heading ${index} grows at 200% zoom`);
            if (scale === 3) assert.ok(heading.cssSize * scale >= desktop[index].cssSize * 2, `heading ${index} reaches twice its original size`);
        }
        if (scale > 1) await page.screenshot({ path: join(output, `article-zoom-${scale * 100}.png`), animations: 'disabled' });
        await page.close();
    }
}

async function checkContainerLayouts(page) {
    await page.setViewportSize({ width: 1440, height: 900 });
    await open(page, pages.topics);
    const filter = page.locator('#filter');
    const topics = page.locator('#threads');
    const wideFilter = await filter.boundingBox();
    assert.ok((await topics.boundingBox()).x > wideFilter.x + wideFilter.width);
    await page.locator('main').evaluate(main => { main.style.maxInlineSize = '60rem'; });
    const narrowFilter = await filter.boundingBox();
    const narrowTopics = await topics.boundingBox();
    assert.equal(narrowTopics.x, narrowFilter.x, 'the forum columns share an edge in a narrow content frame');
    assert.ok(narrowTopics.y >= narrowFilter.y + narrowFilter.height, 'the forum columns stack inside a wide viewport');

    await open(page, pages.thread);
    const post = page.locator('.forum-post').first();
    const portrait = post.locator(':scope > img');
    const body = post.locator(':scope > .postcontent');
    const widePortrait = await portrait.boundingBox();
    assert.equal(widePortrait.width, 60);
    assert.ok((await body.boundingBox()).x > widePortrait.x + widePortrait.width);
    await post.evaluate(article => { article.style.maxInlineSize = '46rem'; });
    const narrowPortrait = await portrait.boundingBox();
    assert.equal(narrowPortrait.width, 36);
    assert.ok((await body.boundingBox()).y >= narrowPortrait.y + narrowPortrait.height - 1, 'the text starts below the portrait in a narrow post');
    assert.equal(await page.locator('.forum-post + .forum-post > img').first().evaluate(img => img.offsetWidth), 60,
        'the adjacent post keeps its wide layout');

    await open(page, pages.composer);
    const composer = page.locator('#newpost');
    const composerPortrait = composer.locator('.composer-author-portrait');
    assert.equal((await composerPortrait.boundingBox()).width, 60);
    await composer.evaluate(section => { section.style.maxInlineSize = '46rem'; });
    assert.equal((await composerPortrait.boundingBox()).width, 36, 'the composer follows the width of its own section');
}

async function checkCharacterBackgrounds(page) {
    for (const [mode, url] of Object.entries({
        create: `/user/createcharacter/${fixture.user}`,
        edit: `/user/editcharacter/${fixture.characters[0]}`,
    })) {
        await page.setViewportSize({ width: 1440, height: 900 });
        await open(page, url);
        for (const name of ['people_key', 'origin_territory_id']) {
            const picker = page.locator(`.background-picker:has(input[name="${name}"])`);
            const first = picker.getByRole('radio').first();
            await first.focus();
            await first.press('ArrowDown');
            const selected = picker.locator('input:checked');
            assert.notEqual(await selected.inputValue(), '');
            const label = picker.locator('label:has(input:checked)');
            const description = picker.locator('.background-picker-description:visible');
            assert.ok(await description.isVisible());
            const wideLabel = await label.boundingBox();
            assert.ok((await description.boundingBox()).x > wideLabel.x + wideLabel.width, 'the description sits beside the choices');
            await picker.locator('..').evaluate(fieldset => { fieldset.style.maxInlineSize = '36rem'; });
            const narrowLabel = await label.boundingBox();
            const narrowDescription = await description.boundingBox();
            assert.equal(narrowDescription.x, narrowLabel.x, 'the description moves into the choices column');
            assert.ok(narrowDescription.y >= narrowLabel.y + narrowLabel.height, 'the description follows the selected choice');
        }
        await page.setViewportSize({ width: 390, height: 900 });
        await page.reload();
        assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1));
        await page.screenshot({ path: join(output, `character-${mode}-390.png`), animations: 'disabled', fullPage: true });
    }
}

async function checkConfirmation(page) {
    await page.setViewportSize({ width: 1440, height: 900 });
    await open(page, pages.composer);
    const deleteLink = page.locator('.forum-post a[href*="/post/delete/"]').first();
    const confirmationUrl = await deleteLink.getAttribute('href');
    await open(page, confirmationUrl);
    const preview = page.locator('article.forum-post');
    const avatar = preview.locator(':scope > img');
    const content = preview.locator(':scope > .postcontent');
    const wideAvatar = await avatar.boundingBox();
    assert.ok((await content.boundingBox()).x >= wideAvatar.x + wideAvatar.width, 'the preview keeps the avatar beside the text');
    const form = page.locator('form[name="deletepost"]');
    assert.equal(await form.locator('input[name="delete"]').inputValue(), '1');
    assert.ok(await form.getByRole('button', { name: 'Beitrag löschen', exact: true }).isEnabled());
    await page.setViewportSize({ width: 320, height: 900 });
    const narrowAvatar = await avatar.boundingBox();
    assert.ok((await content.boundingBox()).y >= narrowAvatar.y + narrowAvatar.height - 1, 'the preview stacks at narrow widths');
    assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1));
    await page.screenshot({ path: join(output, 'post-confirmation-320.png'), animations: 'disabled', fullPage: true });
    const cancel = form.getByRole('link', { name: 'Abbrechen', exact: true });
    await Promise.all([page.waitForURL(/\/thread\/view\/.*#post\d+$/), cancel.press('Enter')]);
    assert.equal(await page.locator(new URL(page.url()).hash).count(), 1);
}

async function checkForumSearchFields(page) {
    await page.setViewportSize({ width: 320, height: 900 });
    await open(page, pages.topics);
    const filter = page.getByRole('search', { name: 'Themen suchen' });
    await filter.getByLabel('Thementitel', { exact: true }).fill('Composer Browser Test');
    const date = filter.getByLabel('Erstellt am oder seit ...', { exact: true });
    if (!await date.isVisible()) await filter.getByText('Erweiterte Filter', { exact: true }).click();
    await date.fill('7d');
    await Promise.all([
        page.waitForNavigation(),
        filter.getByRole('button', { name: 'Filtern', exact: true }).click(),
    ]);
    assert.equal(await filter.getByLabel('Thementitel', { exact: true }).inputValue(), 'Composer Browser Test');
    assert.equal(await date.inputValue(), '7d');
    assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1));
}

async function checkPagination(page) {
    await page.setViewportSize({ width: 320, height: 900 });
    const url = `/thread/view/${fixture.thread}`;
    await open(page, url);
    const top = page.getByRole('navigation', { name: 'Beitragsseiten oberhalb des Themas' });
    await page.getByRole('navigation', { name: 'Beitragsseiten unterhalb des Themas' }).waitFor();
    assert.equal(await top.getByRole('link', { name: 'Seite 1', exact: true }).getAttribute('aria-current'), 'page');
    const next = top.getByRole('link', { name: 'Weiter zur nächsten Seite' });
    assert.ok(await next.locator('.fa-chevron-right[aria-hidden="true"]').isVisible());
    const firstTitle = await page.title();
    assert.match(firstTitle, /^Composer Browser Test \| /);
    const target = await next.boundingBox();
    assert.ok(target.width >= 24 && target.height >= 24, 'pagination links have a usable touch target');
    await top.getByRole('link', { name: 'Seite 2', exact: true }).focus();
    await page.keyboard.press('Tab');
    assert.ok(await next.evaluate(element => element === document.activeElement
        && element.matches(':focus-visible') && parseFloat(getComputedStyle(element).outlineWidth) >= 2));
    await top.screenshot({ path: join(output, 'pagination-320.png'), animations: 'disabled' });
    await Promise.all([page.waitForURL(new URL(`${url}/2`, baseURL).href), next.press('Enter')]);
    assert.equal(await top.getByRole('link', { name: 'Seite 2', exact: true }).getAttribute('aria-current'), 'page');
    assert.equal(await page.title(), firstTitle.replace(' | ', ' – Seite 2 | '));
    assert.equal(await page.getByRole('heading', { level: 1 }).textContent(), 'Composer Browser Test');
    assert.equal(await next.count(), 0);
    const previous = top.getByRole('link', { name: 'Zurück zur vorherigen Seite' });
    assert.equal(await previous.getAttribute('href'), new URL(url, baseURL).href);
    assert.ok(await previous.locator('.fa-chevron-left[aria-hidden="true"]').isVisible());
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
        for (const width of [1440, 960, 830, 768, 390, 320]) {
            await page.setViewportSize({ width, height: 900 });
            for (const [name, url] of Object.entries(pages)) {
                await open(page, url);
                if (!reference && name === 'atlas') await page.locator('[data-map-graphic] svg').waitFor();
                if (!reference) {
                    await checkPageGrid(page, name, width);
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
            if (signedIn) {
                await checkCharacterList(page, true);
                await page.setViewportSize({ width: 1440, height: 900 });
                await open(page, '/');
                await checkAccountMenu(page, true, 1440);
                await checkContainerLayouts(page);
                await checkCharacterBackgrounds(page);
                await checkConfirmation(page);
            }
        }
        await context.close();
    }
    if (!reference) {
        const context = await browser.newContext({ baseURL, javaScriptEnabled: false });
        await pinBanner(context);
        const page = await context.newPage();
        await checkNavigation(page, false, false);
        await checkPagination(page);
        await login(page);
        await checkNavigation(page, true, false);
        await checkCharacterList(page, false);
        await checkForumSearchFields(page);
        await open(page, pages.atlas);
        assert.ok(await page.locator('#territory_children a').first().isVisible());
        await context.close();

        const proof = await browser.newPage({ baseURL });
        await checkAlternateStyles(proof);
        await checkTypography();
        assert.deepEqual(overflow, [], 'Pages fit within the viewport');
    }
    console.log(`Captured presentation screenshots in ${output}`);
} finally {
    await browser.close();
}
