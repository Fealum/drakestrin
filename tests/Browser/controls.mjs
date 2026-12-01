import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';

const { chromium } = await import(process.env.PLAYWRIGHT_MODULE || 'playwright');
const fixture = JSON.parse(await readFile(new URL('../../storage/app/testing/company-browser.json', import.meta.url)));
const composer = JSON.parse(await readFile(new URL('../../storage/app/testing/composer-browser.json', import.meta.url)));
const browser = await chromium.launch({ executablePath: process.env.CHROMIUM_PATH, args: ['--no-sandbox'] });

try {
    for (const javaScriptEnabled of [false, true]) {
        const context = await browser.newContext({ javaScriptEnabled, reducedMotion: 'reduce', baseURL: process.env.BROWSER_BASE_URL || 'http://test-web:8001' });
        const page = await context.newPage();
        const errors = [];
        page.on('pageerror', error => { errors.push(error.message); console.error(error.stack); });
        page.on('console', message => { if (message.type() === 'error') console.error(message.text()); });
        await page.goto('/company/view/' + fixture.company);
        await page.locator('#userbar input[name="email"]').fill('company-browser@example.test');
        await page.locator('#userbar input[name="password"]').fill('browser-test-only');
        await Promise.all([page.waitForNavigation(), page.locator('#userbar input[type="submit"]').click()]);

        for (const width of [1440, 390]) {
            await page.setViewportSize({ width, height: 1000 });
            await page.goto('/company/view/' + fixture.company);
            const secondary = page.locator('.company-people button.button').first();
            assert.deepEqual(await styles(secondary), { background: 'rgb(255, 255, 255)', border: 'rgb(54, 115, 27)', color: 'rgb(40, 91, 20)' });
            await page.locator('h2').first().scrollIntoViewIfNeeded();
            assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1));
            await page.screenshot({ path: '/artifacts/controls-' + width + '-' + javaScriptEnabled + '.png' });
        }

        await page.locator('.company-people a').first().click();
        const edit = page.getByRole('link', { name: 'editieren', exact: true }).first();
        const icon = edit.locator('.option');
        assert.match(await icon.evaluate(element => getComputedStyle(element).maskImage), /edit\.svg/);
        await page.keyboard.press('Tab');
        await edit.focus();
        assert.equal((await styles(icon)).background, 'rgb(54, 115, 27)');
        assert.equal(await edit.evaluate(element => getComputedStyle(element).outlineStyle), 'solid');
        await page.evaluate(() => document.documentElement.style.setProperty('--control-green', '#123456'));
        assert.equal((await styles(icon)).background, 'rgb(18, 52, 86)');
        await page.locator('link[rel="stylesheet"], style').evaluateAll(elements => elements.forEach(element => element.remove()));
        assert.equal(await edit.innerText(), 'editieren');

        await context.clearCookies();
        const threadUrl = '/thread/view/' + composer.thread + '/2';
        await page.goto(threadUrl);
        await page.locator('#userbar input[name="email"]').fill('composer-browser@example.test');
        await page.locator('#userbar input[name="password"]').fill('browser-test-only');
        await Promise.all([page.waitForNavigation(), page.locator('#userbar input[type="submit"]').click()]);
        for (const width of [1440, 390]) {
            await page.setViewportSize({ width, height: 1000 });
            await page.goto(threadUrl);
            const primary = page.locator('.composer-publish');
            const secondary = page.locator('.composer-save');
            assert.deepEqual(await styles(primary), { background: 'rgb(54, 115, 27)', border: 'rgb(54, 115, 27)', color: 'rgb(255, 255, 255)' });
            assert.deepEqual(await styles(secondary), { background: 'rgb(255, 255, 255)', border: 'rgb(54, 115, 27)', color: 'rgb(40, 91, 20)' });
            await primary.hover();
            assert.equal((await styles(primary)).background, 'rgb(40, 91, 20)');
            await page.keyboard.press('Tab');
            await secondary.focus();
            assert.equal(await secondary.evaluate(element => getComputedStyle(element).outlineStyle), 'solid');
            await primary.evaluate(element => element.disabled = true);
            assert.equal((await styles(primary)).background, 'rgb(226, 226, 226)');
            await primary.evaluate(element => element.disabled = false);
            await page.locator('#post-composer').scrollIntoViewIfNeeded();
            assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1));
            await page.screenshot({ path: '/artifacts/controls-composer-' + width + '-' + javaScriptEnabled + '.png' });
        }
        assert.deepEqual(errors, []);
        await context.close();
    }
    console.log('Controls: shared colors and variables, focus, disabled states, crest icons, desktop/mobile and JS/no-JS passed.');
} finally {
    await browser.close();
}

function styles(target) {
    return target.evaluate(element => {
        const style = getComputedStyle(element);
        return { background: style.backgroundColor, border: style.borderTopColor, color: style.color };
    });
}
