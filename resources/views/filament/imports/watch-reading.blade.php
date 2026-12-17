{{-- Asks the page every 3 seconds whether the file has been read; the page reloads itself when it has. --}}
<div wire:poll.3s="checkReading" class="text-sm opacity-70">Checking…</div>
