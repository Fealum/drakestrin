<?php

namespace Tests\Feature;

use DOMDocument;
use DOMElement;
use DOMXPath;
use Illuminate\Support\Facades\Blade;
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

    private function element(string $template, string $query): DOMElement
    {
        $document = new DOMDocument;
        @$document->loadHTML('<?xml encoding="utf-8" ?>'.Blade::render($template));
        $element = (new DOMXPath($document))->query($query)->item(0);
        $this->assertInstanceOf(DOMElement::class, $element);

        return $element;
    }
}
