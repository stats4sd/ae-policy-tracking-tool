<?php

it('refuses an unknown format or a missing file', function () {
    $this->artisan('import:anchor-benchmark nope /no/such/file')->assertFailed();
    $this->artisan('import:anchor-benchmark atlasti /no/such/file.atlasti')->assertFailed();
});
