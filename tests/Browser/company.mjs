import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';
const { chromium } = await import(process.env.PLAYWRIGHT_MODULE || 'playwright');
const fixture = JSON.parse(await readFile(new URL('../../storage/app/testing/company-browser.json', import.meta.url)));
const browser = await chromium.launch({ executablePath: process.env.CHROMIUM_PATH, args: ['--no-sandbox'] });

async function checkFormFields(page, width) {
    for (const [kind, url] of Object.entries({ company: `/company/edit/${fixture.company}`, location: `/location/edit/${fixture.location}` })) {
        const response = await page.goto(url);
        assert.ok(response?.ok(), `${kind} edit form loads`);
        const form = page.locator('form.form-fields');
        const name = form.getByLabel('Name', { exact: true });
        const label = await form.locator('label[for="name"]').boundingBox();
        const input = await name.boundingBox();
        if (width === 1440) {
            assert.ok(input.x >= label.x + label.width - 1, 'short fields sit next to labels in a wide form');
        } else {
            assert.ok(Math.abs(input.x - label.x) <= 1 && input.y >= label.y + label.height - 1, 'fields stack below labels in a narrow form');
        }
        assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1));
        if (kind === 'company') {
            const sector = form.getByLabel('Wirtschaftszweig');
            assert.ok(await sector.isDisabled());
            assert.equal(await sector.getAttribute('aria-describedby'), 'sector-hint');
            assert.equal(await form.locator('input[name="sector"][type="hidden"]').inputValue(), await sector.inputValue());
        }
        if (width === 390) {
            const description = form.getByLabel('Beschreibung');
            const border = await name.evaluate(input => getComputedStyle(input).borderTopColor);
            await name.fill('');
            await description.fill('Text vor dem Speichern');
            await form.evaluate(element => { element.noValidate = true; });
            await Promise.all([page.waitForNavigation(), form.getByRole('button', { name: /speichern/i }).click()]);
            assert.equal(await name.getAttribute('aria-invalid'), 'true');
            assert.equal(await name.getAttribute('aria-describedby'), 'name-error');
            assert.notEqual(await name.evaluate(input => getComputedStyle(input).borderTopColor), border);
            assert.ok(await form.locator('#name-error').isVisible());
            assert.ok(await form.getByRole('alert').isVisible());
            assert.equal(await description.inputValue(), 'Text vor dem Speichern');
        }
        await form.screenshot({ path: `/artifacts/${kind}-form-${width}.png` });
    }
}

try {
    for (const javaScriptEnabled of [false, true]) {
        const context = await browser.newContext({ javaScriptEnabled, baseURL: process.env.BROWSER_BASE_URL || 'http://test-web:8001' });
        const page = await context.newPage();
        const errors = [];
        page.on('pageerror', error => errors.push(error.message));
        await page.goto('/company/view/' + fixture.company);
        assert.equal(await page.locator('#page-heading a[aria-label="Betrieb bearbeiten"]').count(), 0);
        await page.locator('#userbar input[name="email"]').fill('company-browser@example.test');
        await page.locator('#userbar input[name="password"]').fill('browser-test-only');
        await Promise.all([page.waitForNavigation(), page.locator('#userbar input[type="submit"]').click()]);
        for (const width of [1440, 390]) {
            await page.setViewportSize({ width, height: 1000 });
            if (!javaScriptEnabled) await checkFormFields(page, width);
            await page.goto('/company/view/' + fixture.company);
            const inventory = page.locator(`#site-${fixture.site} .company-inventory-columns`);
            const stockLists = inventory.locator('.company-inventory');
            assert.equal(await stockLists.count(), 3);
            assert.equal(await inventory.locator('.company-inventory-row').count(), 3);
            if (width === 1440) {
                await inventory.locator('section > small').first().evaluate(description => {
                    description.textContent += ' Die Produktionsgüter werden von den Beschäftigten des jeweiligen Standorts für laufende Aufträge verwendet.';
                });
                const listTops = await stockLists.evaluateAll(lists => lists.map(list => list.getBoundingClientRect().top));
                assert.ok(Math.max(...listTops) - Math.min(...listTops) <= 1, 'inventory lists align below descriptions of different lengths');
            } else {
                const columnBounds = await inventory.locator(':scope > section').evaluateAll(sections => sections.map(section => {
                    const { x, top, bottom } = section.getBoundingClientRect();
                    return { x, top, bottom };
                }));
                assert.ok(columnBounds.every((section, index) => section.x === columnBounds[0].x
                    && (index === 0 || section.top >= columnBounds[index - 1].bottom)), 'inventory columns stack on mobile');
            }
            await inventory.screenshot({ path: `/artifacts/company-inventory-${width}-${javaScriptEnabled}.png` });
            assert.equal(await page.locator('.company-people > ol').count(), 0);
            const people = page.locator('#company-people > section > ul > li');
            assert.equal(await people.count(), 4);
            for (const row of await people.all()) {
                const name = await row.locator(':scope > a').boundingBox();
                const action = row.locator(':scope > details');
                assert.ok(name);
                if (await action.count()) {
                    const bounds = await action.boundingBox();
                    assert.ok(bounds.x >= name.x + name.width, 'People precede their administrative controls');
                }
                const avatar = row.locator(':scope > .character-link img');
                await avatar.scrollIntoViewIfNeeded();
                await avatar.evaluate(image => image.decode());
                assert.ok(await avatar.evaluate(image => image.complete && image.naturalWidth > 0), 'Character portraits render');
            }
            const owners = await page.locator('#company-people > section').first().boundingBox();
            const managers = await page.locator('#company-people > section').last().boundingBox();
            if (width > 1000) {
                assert.ok(Math.abs(owners.y - managers.y) < 1 && managers.x >= owners.x + owners.width,
                    'Owners and management sit side by side on desktop');
            } else {
                assert.ok(managers.y >= owners.y + owners.height, 'People sections stack on mobile');
            }
            const panel = async details => javaScriptEnabled
                ? page.locator('#' + await details.getAttribute('id') + '-dialog')
                : details.locator('[data-dialog-content]');
            const close = async details => {
                if (javaScriptEnabled) {
                    await page.keyboard.press('Escape');
                    await (await panel(details)).waitFor({ state: 'hidden' });
                    await page.waitForFunction(element => element === document.activeElement,
                        await details.locator('summary').elementHandle());
                } else await details.locator('summary').click();
            };
            const exits = page.locator('details[id^="company-leave-owner-"]');
            assert.equal(await exits.count(), 2, 'Only characters belonging to this account can leave ownership');
            assert.equal(await page.locator('[name="target_owner_id"]').count(), 0);
            assert.equal(await (await panel(exits.first())).locator('form').isVisible(), false);
            const add = page.locator('#company-add-owner');
            const addPanel = await panel(add);
            assert.equal(await addPanel.locator('form').isVisible(), false);
            const heading = await page.locator('#company-owners-heading').boundingBox();
            const create = await add.locator('summary').boundingBox();
            assert.ok(create.x >= heading.x + heading.width && create.y < heading.y + heading.height, 'Create crest sits beside the heading');
            await add.locator('summary').click();
            assert.ok(await addPanel.locator('form').isVisible());
            if (javaScriptEnabled) {
                assert.ok(await addPanel.evaluate(dialog => dialog.matches(':modal')));
                const confirmBounds = await addPanel.locator('button[type="submit"]').boundingBox();
                const cancelBounds = await addPanel.getByRole('button', { name: 'Abbrechen' }).boundingBox();
                assert.ok(Math.abs(confirmBounds.y - cancelBounds.y) < 1, 'Confirm and cancel share one action line');
                assert.equal(await addPanel.locator('.character-selector-id').isVisible(), false);
                await addPanel.getByRole('searchbox').fill('Euphemia');
                await addPanel.getByRole('link', { name: 'Euphemia da Rumata-Drakestrin', exact: true }).first().click();
                assert.ok(await addPanel.locator('input[name="character_id"]').inputValue());
                for (let tab = 0; tab < 6; tab++) {
                    await page.keyboard.press('Tab');
                    assert.ok(await addPanel.evaluate(dialog =>
                        dialog.contains(document.activeElement) || document.activeElement === document.body),
                    'Tab never focuses background content (the browser chrome may receive focus)');
                }
                await page.locator('#page-heading a').evaluate(link => link.focus());
                assert.equal(await page.locator('#page-heading a').evaluate(link => link === document.activeElement), false,
                    'Background controls are inert while the modal is open');
            } else {
                assert.ok(await addPanel.locator('.character-selector-id').isVisible());
                assert.equal(await addPanel.locator('.character-selector-enhanced').isVisible(), false);
            }
            assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1));
            await addPanel.screenshot({ path: '/artifacts/company-appointment-' + width + '-' + javaScriptEnabled + '.png' });
            await close(add);
            await exits.first().locator('summary').click();
            const leavePanel = await panel(exits.first());
            const leaveForm = leavePanel.locator('form');
            assert.equal(await leaveForm.evaluate(form => form.checkValidity()), false);
            await leaveForm.getByRole('checkbox').check();
            assert.equal(await leaveForm.evaluate(form => form.checkValidity()), true);
            assert.equal(await leaveForm.evaluate(form => new FormData(form).get('_method')), 'delete');
            await leavePanel.screenshot({ path: '/artifacts/company-ownership-exit-' + width + '-' + javaScriptEnabled + '.png' });
            await close(exits.first());
            await page.keyboard.press('Tab');
            await exits.first().locator('summary').focus();
            assert.equal(await exits.first().locator('summary').evaluate(summary => getComputedStyle(summary).outlineStyle), 'solid');
            const addManager = page.locator('#company-add-manager');
            await addManager.locator('summary').click();
            assert.ok(await (await panel(addManager)).locator('form').isVisible());
            await close(addManager);
            const dismiss = page.locator('details[id^="company-dismiss-manager-"]');
            assert.equal(await dismiss.count(), 1);
            await dismiss.locator('summary').click();
            const dismissPanel = await panel(dismiss);
            assert.ok(await dismissPanel.getByText('Veumir I. Trent verliert die Befugnisse', { exact: false }).isVisible());
            assert.equal(await dismissPanel.locator('form').evaluate(form => new FormData(form).get('_method')), 'delete');
            await close(dismiss);
            await page.locator('#company-people').screenshot({ path: '/artifacts/company-people-' + width + '-' + javaScriptEnabled + '.png' });
            await addManager.locator('summary').click();
            await Promise.all([page.waitForNavigation(), (await panel(addManager)).getByRole('button', { name: 'Geschäftsführung ernennen', exact: true }).click()]);
            const restored = await panel(page.locator('#company-add-manager'));
            await restored.waitFor({ state: 'visible' });
            assert.ok(await restored.locator('[role="alert"]').isVisible(), 'Validation reopens the relevant form with its errors');
            await close(page.locator('#company-add-manager'));
            const introduction = page.locator('#page-heading');
            assert.equal(await page.locator('main h1').count(), 1);
            assert.ok(await introduction.getByRole('link', { name: 'Betrieb bearbeiten', exact: true }).isVisible());
            assert.equal(await introduction.locator('p').count(), 0);
            assert.ok(await page.locator('#company-introduction').isVisible());
            assert.equal(await introduction.locator('h1').evaluate(element => getComputedStyle(element).color), 'rgb(212, 0, 0)');
            await page.evaluate(() => document.documentElement.style.setProperty('--color-red', '#123456'));
            for (const selector of ['#page-title', '#company-owners-heading']) {
                assert.equal(await page.locator(selector).evaluate(element => getComputedStyle(element).color), 'rgb(18, 52, 86)');
            }
            await page.evaluate(() => document.documentElement.style.removeProperty('--color-red'));
            await introduction.screenshot({ path: '/artifacts/company-introduction-' + width + '-' + javaScriptEnabled + '.png' });
            await introduction.locator('h1').evaluate(element => {
                element.textContent = 'Forstverwaltung der nördlichen Wälder von Pretanz und Hochwald';
            });
            assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1));
            const editBounds = await introduction.getByRole('link', { name: 'Betrieb bearbeiten', exact: true }).boundingBox();
            const headingLines = await introduction.locator('h1').evaluate(element =>
                Array.from(element.getClientRects(), rect => ({ left: rect.left, right: rect.right, top: rect.top, bottom: rect.bottom })));
            assert.ok(headingLines.every(line =>
                line.right <= editBounds.x || line.left >= editBounds.x + editBounds.width ||
                line.bottom <= editBounds.y || line.top >= editBounds.y + editBounds.height),
                'The edit control does not overlap wrapped title lines');
            await introduction.screenshot({ path: '/artifacts/company-introduction-long-' + width + '-' + javaScriptEnabled + '.png' });
            await page.goto('/company/view/' + fixture.company);
            const tabs = page.locator('#company-site-tabs');
            const headquarters = tabs.locator('a[href="#site-' + fixture.site + '"]');
            const secondTab = tabs.locator('a[href="#site-' + fixture.second + '"]');
            const active = async link => link.evaluate(element =>
                getComputedStyle(element).borderBottomColor === getComputedStyle(document.documentElement).getPropertyValue('--control-green').trim()
                || getComputedStyle(element).borderBottomColor === 'rgb(54, 115, 27)');
            assert.ok(await headquarters.getByRole('img', { name: 'Hauptsitz', exact: true }).isVisible());
            assert.ok(await active(headquarters), 'The default site is marked active without JavaScript');
            assert.equal(await tabs.locator('li').last().locator('a').getAttribute('href'), '#company-add-site');
            await tabs.evaluate(list => window.scrollBy(0, list.getBoundingClientRect().top - 220));
            const scrollBefore = await page.evaluate(() => window.scrollY);
            const checkOffset = async () => {
                const navbar = await page.locator('body > header').boundingBox();
                const tabStrip = await tabs.boundingBox();
                assert.ok(tabStrip.y >= navbar.y + navbar.height - 1, 'Anchor navigation keeps the tab strip below the sticky header');
            };
            await secondTab.click();
            assert.ok(await active(secondTab));
            assert.equal(await active(headquarters), false);
            if (javaScriptEnabled) {
                assert.equal(await page.evaluate(() => window.scrollY), scrollBefore, 'Clicking another tab does not scroll');
                assert.equal(await tabs.getAttribute('role'), 'tablist');
                assert.equal(await secondTab.getAttribute('aria-selected'), 'true');
                assert.equal(await headquarters.getAttribute('tabindex'), '-1');
                await secondTab.press('ArrowLeft');
                assert.equal(await headquarters.getAttribute('aria-selected'), 'true');
                assert.ok(await headquarters.evaluate(link => link === document.activeElement));
                await headquarters.press('End');
                assert.equal(await tabs.getByRole('tab', { name: 'Weiteren Standort anlegen' }).getAttribute('aria-selected'), 'true');
                assert.ok(await page.locator('#company-add-site').isVisible());
                assert.equal(await page.evaluate(() => window.scrollY), scrollBefore, 'Keyboard navigation does not scroll');
                await page.evaluate(() => history.back());
                await page.waitForFunction(id => document.getElementById(id + '-tab').getAttribute('aria-selected') === 'true', 'site-' + fixture.site);
                await page.evaluate(() => history.forward());
                await page.waitForFunction(() => !document.getElementById('company-add-site').hidden);
            } else {
                assert.equal(await tabs.getAttribute('role'), null, 'Unenhanced navigation remains ordinary links');
                await checkOffset();
            }
            await headquarters.click();
            assert.ok(await active(headquarters));
            assert.equal(await active(secondTab), false);
            if (!javaScriptEnabled) await checkOffset();
            assert.ok(await page.locator('#site-' + fixture.site).isVisible());
            const editSite = page.locator('#company-edit-site-' + fixture.site);
            await editSite.locator('summary').click();
            const siteEditor = await panel(editSite);
            assert.ok(await siteEditor.locator('select[name="location_id"]').isDisabled(), 'Occupied sites cannot be relocated');
            assert.equal(await siteEditor.locator('input[type="hidden"][name="location_id"]').inputValue(), String(fixture.location));
            assert.ok(await siteEditor.locator('input[name="name"]').isEditable(), 'Renaming remains available');
            await siteEditor.screenshot({ path: '/artifacts/company-site-editor-' + width + '-' + javaScriptEnabled + '.png' });
            await close(editSite);
            await tabs.getByRole(javaScriptEnabled ? 'tab' : 'link', { name: 'Weiteren Standort anlegen', exact: true }).click();
            const newSite = page.locator('#company-add-site');
            assert.ok(await newSite.isVisible());
            assert.equal(await page.locator('#site-' + fixture.site).isVisible(), false);
            await newSite.locator('input[name="name"]').fill('Zusatzstandort');
            await newSite.locator('select[name="location_id"]').selectOption(String(fixture.location));
            await Promise.all([page.waitForNavigation(), newSite.getByRole('button', { name: 'Standort anlegen', exact: true }).click()]);
            assert.ok(page.url().endsWith('#company-add-site'));
            assert.ok(await newSite.isVisible());
            assert.equal(await newSite.locator('input[name="name"]').inputValue(), 'Zusatzstandort');
            assert.equal(await newSite.getByLabel('Ort', { exact: true }).getAttribute('aria-describedby'), 'company-add-site-location-error');
            assert.ok(await newSite.locator('#company-add-site-location-error').isVisible());
            assert.equal(await page.locator('#company-validation-errors').count(), 1);
            assert.ok(await newSite.getByRole('alert').isVisible());
            await headquarters.click();
            await tabs.screenshot({ path: '/artifacts/company-site-tabs-' + width + '-' + javaScriptEnabled + '.png' });
            assert.ok(await page.getByText('Wayront Sayarmel', { exact: true }).isVisible());
            const mainSite = page.locator('#site-' + fixture.site);
            const summary = mainSite.getByRole('region', { name: 'Standortübersicht' }).locator('dl');
            const recipe = mainSite.locator('.company-task-recipe');
            const worker = mainSite.locator('.company-worker-groups .company-people > ul > li').filter({ has: page.locator('.company-task-recipe') });
            const name = await worker.locator('.character-link > span').boundingBox();
            const wage = await worker.locator(':scope > small').boundingBox();
            assert.ok(name && wage && Math.abs(name.x - wage.x) <= 1, 'Wage details align under the worker name');
            const siteTitle = await mainSite.locator(':scope > header > h3').boundingBox();
            const editCrest = await mainSite.locator(':scope > header summary').boundingBox();
            assert.ok(siteTitle && editCrest && Math.abs(editCrest.x - siteTitle.x - siteTitle.width) <= 12,
                'The edit crest sits next to the site title');
            assert.ok(await recipe.locator('summary img').count() >= 3);
            assert.ok(await recipe.locator('summary .company-recipe-process img').isVisible());
            await recipe.locator('summary').click();
            assert.ok(await recipe.getByText('Material:', { exact: false }).isVisible());
            await recipe.screenshot({path: '/artifacts/company-recipe-' + width + '-' + javaScriptEnabled + '.png'});
            await recipe.locator('summary').click();
            const overviewColumns = await mainSite.locator('.company-site-overview > *').all();
            const workerColumns = await mainSite.locator('.company-worker-groups > :is(div, section)').all();
            assert.equal(overviewColumns.length, 2);
            assert.equal(workerColumns.length, 3);
            assert.deepEqual(await workerColumns[0].locator('h5').allTextContents(), ['Schreiber', 'Fuhrleute']);
            for (const columns of [overviewColumns, workerColumns]) {
                for (let index = 1; index < columns.length; index++) {
                    const previous = await columns[index - 1].boundingBox();
                    const current = await columns[index].boundingBox();
                    assert.ok(previous && current);
                    if (width === 1440) {
                        assert.ok(current.x >= previous.x + previous.width - 1 && Math.abs(current.y - previous.y) < 1);
                    } else {
                        assert.ok(Math.abs(current.x - previous.x) < 1 && current.y >= previous.y + previous.height - 1);
                    }
                }
            }
            assert.ok(await summary.getByText('Arbeitszeit', { exact: true }).isVisible());
            assert.ok(await summary.getByText('Ausstehende Löhne', { exact: true }).isVisible());
            const workHours = summary.locator('details[id$="-schedule"]');
            await workHours.locator('summary').click();
            const schedule = await panel(workHours);
            assert.equal(await schedule.locator('select[name="start_hour"]').inputValue(), '8');
            assert.ok(await schedule.getByRole('button', { name: 'Arbeitszeit speichern' }).isVisible());
            await close(workHours);
            const clerks = mainSite.getByRole('region', { name: 'Schreiber', exact: true });
            const hire = clerks.getByRole('button', { name: 'Schreiber einstellen', exact: true });
            assert.equal(await summary.getByRole('button', { name: 'Löhne auszahlen' }).count(), 0);
            await Promise.all([page.waitForNavigation(), hire.click()]);
            assert.ok(page.url().endsWith('#site-' + fixture.site));
            assert.equal(await summary.getByRole('button', { name: 'Löhne auszahlen' }).count(), 0);
            assert.equal(await hire.count(), 0);
            assert.ok(await clerks.locator('li .character-link img').isVisible());
            assert.match(await clerks.locator('li > small > time').textContent(), /^\d{2}\.\d{2}\.\d{4}$/);
            await summary.screenshot({ path: '/artifacts/company-site-summary-' + width + '-' + javaScriptEnabled + '.png' });
            await clerks.screenshot({ path: '/artifacts/company-workers-' + width + '-' + javaScriptEnabled + '.png' });
            const fire = clerks.locator('details[id$="-dismiss"]');
            await fire.locator('summary').click();
            const fireButton = (await panel(fire)).getByRole('button', { name: 'Entlassen', exact: true });
            await Promise.all([page.waitForNavigation(), fireButton.click()]);
            assert.ok(page.url().endsWith('#site-' + fixture.site));
            assert.equal(await fire.count(), 0);
            const journal = mainSite.locator('.site-history');
            assert.equal(await journal.getByText('Erfasst:', { exact: false }).count(), 0);
            const journalEntry = journal.locator('details').last();
            await journalEntry.locator('summary').click();
            assert.ok(await journalEntry.evaluate(element => element.open));
            await journalEntry.locator('summary').click();
            assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1));
            await page.screenshot({ path: '/artifacts/company-' + width + '-' + javaScriptEnabled + '.png', fullPage: true });
            await Promise.all([
                page.waitForURL('**/sites/' + fixture.site + '/history'),
                mainSite.getByRole('link', { name: 'Gesamter Verlauf' }).click(),
            ]);
            await page.locator('.site-history summary > strong')
                .filter({ hasText: 'Wayront Sayarmel · eingestellt' }).waitFor({ state: 'visible' });
            await page.getByLabel('Produktion', { exact: true }).check();
            await Promise.all([page.waitForNavigation(), page.getByRole('button', { name: 'Anzeigen', exact: true }).click()]);
            assert.ok(page.url().includes('filter=production'));
            await page.goto('/company/worker/' + fixture.worker);
            assert.equal(await page.locator('#page-heading h1').count(), 1);
            assert.equal(await page.locator('#page-heading [role="group"]').count(), 0);
            assert.ok(await page.getByText('Lohn bezahlt bis', { exact: false }).isVisible());
            await page.goto('/company/view/' + fixture.company + '#site-' + fixture.second);
            assert.ok(await page.locator('#site-' + fixture.second).isVisible(), 'A direct fragment link opens the correct site');
            assert.ok(await active(secondTab));
            const sitePeople = page.locator('#site-' + fixture.second).getByRole('region', { name: 'Standortvertretung' });
            const appoint = sitePeople.locator('details[id$="-appoint-representative"]');
            const appointSummary = appoint.locator('summary');
            await appointSummary.scrollIntoViewIfNeeded();
            const siteHeading = await sitePeople.getByRole('heading', { name: 'Standortvertretung', exact: true }).boundingBox();
            const createCrest = await appointSummary.boundingBox();
            assert.ok(createCrest.x >= siteHeading.x + siteHeading.width && createCrest.y < siteHeading.y + siteHeading.height);
            assert.ok(await appointSummary.locator('.option.create').count());
            await appointSummary.click();
            const appointment = await panel(appoint);
            assert.equal(await appointment.locator('input[name="company_site_id"]').inputValue(), String(fixture.second));
            const submitAppointment = appointment.getByRole('button', { name: 'Bevollmächtigen', exact: true });
            await appointment.getByRole('radio', { name: 'Verkäufer' }).check();
            await Promise.all([page.waitForNavigation(), submitAppointment.click()]);
            assert.ok(page.url().endsWith('#site-' + fixture.second));
            assert.ok(await appointment.getByRole('alert').isVisible());
            assert.ok(await appointment.getByRole('radio', { name: 'Verkäufer' }).isChecked());
            const characterName = 'Lene von der Browserforsterei';
            if (javaScriptEnabled) {
                assert.ok(await appointment.evaluate(dialog => dialog.matches(':modal')));
                await appointment.getByRole('searchbox').fill(characterName);
                await appointment.getByRole('link', { name: characterName }).click();
            } else {
                await appointment.getByRole('spinbutton', { name: 'Charakter' }).fill(String(fixture.site_character));
            }
            await Promise.all([page.waitForNavigation(), submitAppointment.click()]);
            assert.ok(page.url().endsWith('#site-' + fixture.second));
            const representative = sitePeople.getByRole('link', { name: characterName });
            assert.ok(await representative.locator('img').isVisible());
            assert.equal(await sitePeople.locator('li small').textContent(), 'Verkäufer');
            await sitePeople.screenshot({ path: '/artifacts/company-site-representatives-' + width + '-' + javaScriptEnabled + '.png' });
            const removeRepresentative = sitePeople.locator('details[id*="-dismiss-representative-"]');
            assert.ok(await removeRepresentative.locator('summary .option.delete').count());
            await removeRepresentative.locator('summary').click();
            const dismissal = await panel(removeRepresentative);
            assert.ok(await dismissal.getByText(characterName + ' verliert die Befugnisse', { exact: false }).isVisible());
            await Promise.all([page.waitForNavigation(), dismissal.getByRole('button', { name: 'Bevollmächtigung beenden' }).click()]);
            assert.ok(page.url().endsWith('#site-' + fixture.second));
            assert.equal(await representative.count(), 0);
        }
        await page.goto('/company/view/' + fixture.company);
        await page.locator('link[rel="stylesheet"], style').evaluateAll(nodes => nodes.forEach(node => node.remove()));
        assert.equal(await page.locator('#company-site-area > section').count(), 3);
        if (!javaScriptEnabled) {
            assert.ok(await page.locator('#site-' + fixture.second).isVisible());
            assert.ok(await page.locator('#company-add-site').isVisible());
        }
        assert.deepEqual(errors, []);
        await context.close();
    }
    console.log('Company UI: desktop/mobile, JS/no-JS, site tabs, history filters and unstyled sections passed.');
} finally {
    await browser.close();
}
