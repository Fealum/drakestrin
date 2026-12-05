<?php

namespace Tests\Feature;

use DOMDocument;
use DOMElement;
use DOMXPath;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\MessageBag;
use Illuminate\Support\ViewErrorBag;
use Tests\TestCase;

class ControlComponentTest extends TestCase
{
    public function test_buttons_do_not_submit_a_form_unless_requested(): void
    {
        $button = $this->element('<x-button>Save</x-button>', '//button');

        $this->assertSame('button', $button->getAttribute('type'));
        $this->assertSame('button', $button->getAttribute('class'));
        $this->assertSame('Save', trim($button->textContent));
    }

    public function test_buttons_preserve_submit_and_progressive_enhancement_attributes(): void
    {
        $button = $this->element(
            '<x-button type="submit" variant="primary" class="composer-publish" form="composer" name="intent" value="publish" formnovalidate x-on:click="save()" hx-target="#composer">Publish</x-button>',
            '//button',
        );

        foreach (['type' => 'submit', 'form' => 'composer', 'name' => 'intent', 'value' => 'publish', 'x-on:click' => 'save()', 'hx-target' => '#composer'] as $name => $value) {
            $this->assertSame($value, $button->getAttribute($name));
        }
        $this->assertTrue($button->hasAttribute('formnovalidate'));
        $this->assertSame('button button--primary composer-publish', $button->getAttribute('class'));
    }

    public function test_reset_and_disabled_buttons_keep_native_semantics(): void
    {
        $button = $this->element('<x-button type="reset" :disabled="true">Reset</x-button>', '//button');

        $this->assertSame('reset', $button->getAttribute('type'));
        $this->assertTrue($button->hasAttribute('disabled'));
    }

    public function test_plain_buttons_do_not_receive_text_button_styles(): void
    {
        $button = $this->element('<x-button variant="plain" class="toolbar">Bold</x-button>', '//button');

        $this->assertSame('toolbar', $button->getAttribute('class'));
    }

    public function test_text_button_icons_are_decorative_and_keep_a_visible_label(): void
    {
        $button = $this->element('<x-button icon="save">Save changes</x-button>', '//button');
        $icon = $button->getElementsByTagName('span')->item(0);

        $this->assertSame('fa fa-save', $icon->getAttribute('class'));
        $this->assertSame('true', $icon->getAttribute('aria-hidden'));
        $this->assertSame('Save changes', trim($button->textContent));
    }

    public function test_icon_links_have_an_accessible_name_and_the_existing_crest(): void
    {
        $link = $this->element('<x-icon-action icon="edit" label="Edit & review" href="/edit?x=1&y=2" />', '//a');
        $icon = $link->getElementsByTagName('span')->item(0);

        $this->assertSame('/edit?x=1&y=2', $link->getAttribute('href'));
        $this->assertSame('Edit & review', $link->getAttribute('aria-label'));
        $this->assertSame('Edit & review', $link->getAttribute('title'));
        $this->assertSame('option edit', $icon->getAttribute('class'));
        $this->assertSame('true', $icon->getAttribute('aria-hidden'));
        $this->assertFalse($link->hasAttribute('type'));
    }

    public function test_icon_submit_buttons_preserve_external_form_association(): void
    {
        $button = $this->element('<x-icon-action icon="quote" label="Quote" type="submit" form="composer" formnovalidate name="intent" value="quote:42" />', '//button');

        $this->assertSame('submit', $button->getAttribute('type'));
        $this->assertSame('composer', $button->getAttribute('form'));
        $this->assertSame('intent', $button->getAttribute('name'));
        $this->assertSame('quote:42', $button->getAttribute('value'));
        $this->assertTrue($button->hasAttribute('formnovalidate'));
        $this->assertSame('icon-action', $button->getAttribute('class'));
    }

    public function test_disabled_icon_actions_keep_their_explanation_and_direction(): void
    {
        $button = $this->element('<x-icon-action icon="move-up" label="Move up" title="A scene is required" :disabled="true" data-direction="up" />', '//button');

        $this->assertTrue($button->hasAttribute('disabled'));
        $this->assertSame('button', $button->getAttribute('type'));
        $this->assertSame('Move up', $button->getAttribute('aria-label'));
        $this->assertSame('A scene is required', $button->getAttribute('title'));
        $this->assertSame('up', $button->getAttribute('data-direction'));
    }

    public function test_smiley_toolbar_buttons_preserve_their_code_without_raw_blade_directives(): void
    {
        $button = $this->element('<x-bbcode-toolbar />', '//button[@data-code=":)"]');

        $this->assertSame('insertSmiley($el.dataset.code)', $button->getAttribute('x-on:click'));
        $this->assertSame(':)', $button->getElementsByTagName('img')->item(0)->getAttribute('alt'));
    }

    public function test_icon_dialogs_keep_a_native_disclosure_and_the_original_form_without_javascript(): void
    {
        $details = $this->element(
            '<x-icon-dialog id="appoint-owner" icon="create" label="Add an owner" :open="true"><form method="post" action="/owners"><input name="character_id"><x-button type="submit">Add</x-button></form></x-icon-dialog>',
            '//details',
        );

        $this->assertSame('appoint-owner', $details->getAttribute('id'));
        $this->assertTrue($details->hasAttribute('data-dialog'));
        $this->assertTrue($details->hasAttribute('open'));
        $this->assertSame('Add an owner', $details->getElementsByTagName('summary')->item(0)->getAttribute('aria-label'));
        $this->assertSame('appoint-owner-title', $details->getElementsByTagName('section')->item(0)->getAttribute('aria-labelledby'));
        $this->assertSame('/owners', $details->getElementsByTagName('form')->item(0)->getAttribute('action'));
        $this->assertTrue($details->getElementsByTagName('footer')->item(0)->hasAttribute('hidden'));
        $this->assertSame(0, $details->getElementsByTagName('dialog')->length);
    }

    public function test_pagination_shows_a_compact_window_and_keeps_query_parameters(): void
    {
        $paginator = (new LengthAwarePaginator([], 2000, 20, 50, ['path' => '/transfers', 'pageName' => 'transfers']))
            ->appends(['filter' => 'production', 'history_snapshot' => 'snapshot']);
        $nav = $this->element('<x-pagination :paginator="$paginator" label="Transaktionsseiten" />', '//nav', compact('paginator'));
        $xpath = new DOMXPath($nav->ownerDocument);
        $this->assertSame('Transaktionsseiten', $nav->getAttribute('aria-label'));
        $this->assertSame(['1', '49', '50', '51', '100'], array_map(
            fn (DOMElement $link) => trim($link->textContent),
            iterator_to_array($xpath->query('.//a[not(@rel)]', $nav)),
        ));
        $this->assertSame(2, $xpath->query('.//li[span[@aria-hidden="true"]]', $nav)->length);
        $this->assertSame('Seite 50', $xpath->query('.//a[@aria-current="page"]', $nav)->item(0)->getAttribute('aria-label'));

        $next = $xpath->query('.//a[@rel="next"]', $nav)->item(0);
        $this->assertSame('fa fa-chevron-right', $next->getElementsByTagName('span')->item(0)->getAttribute('class'));
        $this->assertSame('Weiter zur nächsten Seite', trim($next->textContent));
        parse_str(parse_url($next->getAttribute('href'), PHP_URL_QUERY), $query);
        $this->assertSame(['filter' => 'production', 'history_snapshot' => 'snapshot', 'transfers' => '51'], $query);
    }

    public function test_pagination_preserves_path_urls_and_the_special_first_page(): void
    {
        $paginator = new LengthAwarePaginator([], 40, 20, 2);
        $nav = $this->element(
            '<x-pagination :paginator="$paginator" label="Themenseiten" base-url="/board/filter" first-page-url="/board" />',
            '//nav',
            compact('paginator'),
        );
        $xpath = new DOMXPath($nav->ownerDocument);
        $previous = $xpath->query('.//a[@rel="prev"]', $nav)->item(0);
        $this->assertSame('/board', $previous->getAttribute('href'));
        $this->assertSame('fa fa-chevron-left', $previous->getElementsByTagName('span')->item(0)->getAttribute('class'));
        $this->assertSame('Zurück zur vorherigen Seite', trim($previous->textContent));
        $this->assertSame('/board/filter/2', $xpath->query('.//a[@aria-current="page"]', $nav)->item(0)->getAttribute('href'));
        $this->assertSame(0, $xpath->query('.//a[@rel="next"]', $nav)->length);
    }

    public function test_pagination_is_hidden_when_all_results_fit_on_one_page(): void
    {
        $paginator = new LengthAwarePaginator([], 3, 20, 1);

        $this->assertSame('', trim(Blade::render('<x-pagination :paginator="$paginator" label="Seiten" />', compact('paginator'))));
    }

    public function test_form_field_links_the_control_to_its_hint_and_validation_error(): void
    {
        $this->withSession(['errors' => (new ViewErrorBag)->put('default', new MessageBag([
            'sector' => ['Wähle einen Wirtschaftszweig.'],
        ]))]);

        $field = $this->element(
            '<x-form.field id="company-sector" label="Wirtschaftszweig" hint="Wähle den passenden Zweig." error-key="sector">'
            .'<select {{ $component->controlAttributes() }} name="sector"><option value="2">Handwerk</option></select>'
            .'</x-form.field>',
            '//p',
        );

        $select = $field->getElementsByTagName('select')->item(0);
        $this->assertSame('company-sector', $field->getElementsByTagName('label')->item(0)->getAttribute('for'));
        $this->assertSame('company-sector', $select->getAttribute('id'));
        $this->assertSame('sector', $select->getAttribute('name'));
        $this->assertSame('true', $select->getAttribute('aria-invalid'));
        $this->assertSame('company-sector-hint company-sector-error', $select->getAttribute('aria-describedby'));
        $this->assertSame('company-sector-hint', $field->getElementsByTagName('small')->item(0)->getAttribute('id'));
        $this->assertSame('company-sector-error', $field->getElementsByTagName('span')->item(0)->getAttribute('id'));
        $this->assertStringContainsString('Wähle einen Wirtschaftszweig.', $field->textContent);
    }

    public function test_textinput_keeps_native_attributes_and_existing_descriptions(): void
    {
        $this->withSession(['errors' => (new ViewErrorBag)->put('default', new MessageBag([
            'email' => ['Prüfe deine E-Mail-Adresse.'],
        ]))]);

        $field = $this->element(
            '<x-textinput formname="login" inputname="email" displayname="E-Mail" type="email" id="login-email" autocomplete="email" aria-describedby="email-help" :required="true" />',
            '//p',
        );
        $input = $field->getElementsByTagName('input')->item(0);

        $this->assertSame('login-email', $input->getAttribute('id'));
        $this->assertSame('login-email', $field->getElementsByTagName('label')->item(0)->getAttribute('for'));
        $this->assertSame('email', $input->getAttribute('name'));
        $this->assertSame('email', $input->getAttribute('autocomplete'));
        $this->assertTrue($input->hasAttribute('required'));
        $this->assertSame('email-help login-email-error', $input->getAttribute('aria-describedby'));
    }

    private function element(string $template, string $query, array $data = []): DOMElement
    {
        $document = new DOMDocument;
        @$document->loadHTML('<?xml encoding="utf-8" ?>'.Blade::render($template, $data));
        $element = (new DOMXPath($document))->query($query)->item(0);
        $this->assertInstanceOf(DOMElement::class, $element);

        return $element;
    }
}
