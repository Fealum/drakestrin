<?php

namespace App\View\Components\Form;

use Illuminate\Contracts\View\View;
use Illuminate\View\Component;
use Illuminate\View\ComponentAttributeBag;

class Field extends Component
{
    public ?string $error;

    public function __construct(
        public string $id,
        public string $label,
        public ?string $hint = null,
        ?string $errorKey = null,
        bool $showError = true,
        public bool $hideLabel = false,
    ) {
        $this->error = $showError ? (session()->get('errors')?->first($errorKey ?? $id) ?: null) : null;
    }

    public function controlAttributes(?ComponentAttributeBag $attributes = null): ComponentAttributeBag
    {
        $attributes ??= new ComponentAttributeBag;
        $description = implode(' ', array_filter([
            $attributes->get('aria-describedby'),
            $this->hint !== null ? $this->id.'-hint' : null,
            $this->error !== null ? $this->id.'-error' : null,
        ]));

        return $attributes->except(['id', 'aria-describedby', 'aria-invalid'])->merge([
            'id' => $this->id,
            'aria-describedby' => $description !== '' ? $description : null,
            'aria-invalid' => $this->error !== null ? 'true' : $attributes->get('aria-invalid'),
        ]);
    }

    public function render(): View
    {
        return view('components.form.field');
    }
}
