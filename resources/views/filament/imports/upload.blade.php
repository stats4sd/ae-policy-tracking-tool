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

    <input
        type="file"
        accept=".atlasti"
        x-on:change="pick($event)"
        x-bind:disabled="busy"
        class="block w-full text-sm"
    />

    <div x-show="busy" x-cloak class="space-y-1">
        <div class="h-2 w-full overflow-hidden rounded bg-gray-200">
            <div class="h-2 rounded bg-primary-600" x-bind:style="'width: ' + percent + '%'"></div>
        </div>
        <p class="text-sm" x-text="percent + '% sent'"></p>
    </div>

    <p x-show="error" x-cloak class="text-sm text-danger-600" x-text="error"></p>

    <button
        type="button"
        x-on:click="start()"
        x-bind:disabled="!file || busy"
        class="fi-btn fi-btn-size-md rounded-lg bg-primary-600 px-4 py-2 text-sm font-semibold text-white disabled:opacity-50"
    >
        <span x-show="!busy">Upload and read the file</span>
        <span x-show="busy" x-cloak>Uploading…</span>
    </button>
</div>
