{{-- Asks the page every 3 seconds whether the import has moved on (file read, build finished); the page reloads itself when it has. --}}
<div wire:poll.3s="checkProgress" class="text-sm opacity-70">Checking…</div>
