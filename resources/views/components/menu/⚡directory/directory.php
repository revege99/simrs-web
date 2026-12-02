<?php

use App\Actions\KhanzaMenu;
use Livewire\Attributes\Computed;
use Livewire\Component;

new class extends Component
{
    #[Computed]
    public function links(): array
    {
        $links = app(KhanzaMenu::class)->links(auth()->user());
        array_shift($links);

        return $links;
    }
};
