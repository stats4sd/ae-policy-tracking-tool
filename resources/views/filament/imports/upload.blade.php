{{-- The browser upload of a project file (spec 6.1): the file is sent in pieces, one request each, and put together on the server. --}}
<div
    x-data="{
        file: null,
        busy: false,
        sent: 0,
        total: 0,
        error: null,
        uploadId: null,
        get percent() { return this.total ? Math.floor((this.sent / this.total) * 100) : 0 },
        pick(event) { this.file = event.target.files[0] ?? null; this.error = null; this.sent = 0 },
        async call(method, url, body, contentType) {
            const headers = {
                'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content,
                'Accept': 'application/json',
            }
            if (contentType) headers['Content-Type'] = contentType
            const response = await fetch(url, { method, headers, body, credentials: 'same-origin' })
            const data = await response.json().catch(() => ({}))
            if (!response.ok) {
                const message = data.message ?? (data.errors ? Object.values(data.errors).flat().join(' ') : 'The server refused the request (' + response.status + ').')
                const failure = new Error(message)
                failure.retry = response.status >= 500 || response.status === 0
                throw failure
            }
            return data
        },
        async start() {
            if (!this.file || this.busy) return
            this.busy = true
            this.error = null
            this.sent = 0
            this.total = this.file.size
            try {
                const begun = await this.call('POST', '{{ route('import-uploads.begin') }}', JSON.stringify({
                    assessment_id: {{ $assessmentId }},
                    format: 'atlasti',
                    filename: this.file.name,
                    size: this.file.size,
                }), 'application/json')
                this.uploadId = begun.id
                for (let index = 0; index < begun.chunks; index++) {
                    const piece = this.file.slice(index * begun.chunk_size, (index + 1) * begun.chunk_size)
                    let attempt = 0
                    while (true) {
                        try {
                            await this.call('PUT', '{{ url('import-uploads') }}/' + begun.id + '/chunks/' + index, piece, 'application/octet-stream')
                            break
                        } catch (failure) {
                            attempt++
                            if (attempt >= 4 || failure.retry === false) throw failure
                            await new Promise((resolve) => setTimeout(resolve, 1000 * attempt))
                        }
                    }
                    this.sent += piece.size
                }
                const done = await this.call('POST', '{{ url('import-uploads') }}/' + begun.id + '/finish')
                window.location.href = done.url
            } catch (failure) {
                this.error = failure.message
                this.busy = false
                if (this.uploadId) {
                    this.call('DELETE', '{{ url('import-uploads') }}/' + this.uploadId).catch(() => {})
                    this.uploadId = null
                }
            }
        },
    }"
    class="space-y-4"
>
    <p class="text-sm text-gray-600 dark:text-gray-300">
        Choose an Atlas.ti project file (.atlasti). Large files are sent in pieces, so this can take several minutes.
        Keep this window open until it is done. The file is read in the background afterwards.
    </p>

    <input type="file" accept=".atlasti" x-ref="input" x-on:change="pick($event)" x-bind:disabled="busy" style="display: none" />

    <div
        x-on:click="if (!busy) $refs.input.click()"
        x-on:dragover.prevent
        x-on:drop.prevent="if (!busy && $event.dataTransfer.files[0]) { file = $event.dataTransfer.files[0]; error = null; sent = 0 }"
        style="border: 2px dashed #9ca3af; border-radius: 0.5rem; padding: 2rem 1rem; text-align: center; cursor: pointer;"
    >
        <p style="font-weight: 600;" x-show="!file">Click here to choose a .atlasti file, or drop it here</p>
        <p style="font-weight: 600;" x-show="file" x-cloak x-text="file ? file.name : ''"></p>
        <p style="font-size: 0.875rem; opacity: 0.7;" x-show="file" x-cloak x-text="file ? (file.size / 1000000).toFixed(1) + ' MB. Click to choose another file.' : ''"></p>
    </div>

    <div x-show="busy" x-cloak style="margin-top: 0.5rem;">
        <div style="height: 0.5rem; width: 100%; overflow: hidden; border-radius: 0.25rem; background: #e5e7eb;">
            <div style="height: 0.5rem; border-radius: 0.25rem; background: #059669;" x-bind:style="'width: ' + percent + '%'"></div>
        </div>
        <p class="text-sm" x-text="percent + '% sent'"></p>
    </div>

    <p x-show="error" x-cloak class="text-sm" style="color: #dc2626;" x-text="error"></p>

    <x-filament::button type="button" x-on:click="start()" x-bind:disabled="!file || busy">
        <span x-show="!busy">Upload and read the file</span>
        <span x-show="busy" x-cloak>Uploading…</span>
    </x-filament::button>
</div>
