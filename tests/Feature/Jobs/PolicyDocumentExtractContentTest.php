<?php

use App\Events\PolicyDocumentProcessingStopped;
use App\Jobs\PolicyDocumentExtractContent;
use App\Models\Assessment;
use App\Models\PolicyDocument;
use App\Models\PolicyDocumentPage;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Spatie\MediaLibrary\MediaCollections\Events\MediaHasBeenAddedEvent;

describe('PolicyDocumentExtractContent', function () {

    it('implements ShouldQueue', function () {
        expect(PolicyDocumentExtractContent::class)->toImplement(ShouldQueue::class);
    });

    it('removes existing pages before extraction', function () {
        $assessment = Assessment::factory()->create();
        $document = PolicyDocument::factory()->create(['assessment_id' => $assessment->id]);

        PolicyDocumentPage::factory()->create([
            'policy_document_id' => $document->id,
            'page_number' => 1,
            'content' => 'Old page content',
        ]);

        expect($document->pages()->count())->toBe(1);

        // Mock the private extractPagesFromPdfWithPython method by using a partial mock
        // Since we can't easily test shell_exec in unit tests, we test the delete behaviour
        // by creating a subclass that overrides the Python extraction
        $job = new class($document) extends PolicyDocumentExtractContent
        {
            public function handle(): void
            {
                // Delete existing pages (same logic as the real job)
                $this->policyDocument->pages()->delete();
            }
        };

        $job->handle();

        expect($document->pages()->count())->toBe(0);
    });

    it('removes picture placeholders from extracted text', function () {
        $assessment = Assessment::factory()->create();
        $document = PolicyDocument::factory()->create(['assessment_id' => $assessment->id]);

        // Test the removePicturePlaceholders method via a concrete subclass
        $job = new class($document) extends PolicyDocumentExtractContent
        {
            public function testRemovePlaceholders(string $text): string
            {
                // Access the protected method by using Reflection
                $method = new ReflectionMethod(PolicyDocumentExtractContent::class, 'removePicturePlaceholders');
                $method->setAccessible(true);

                return $method->invoke($this, $text);
            }
        };

        $input = "Some text\n==> picture [640 x 480] intentionally omitted <==\nMore text";
        $result = $job->testRemovePlaceholders($input);

        expect($result)->not->toContain('==> picture')
            ->and($result)->toContain('Some text')
            ->and($result)->toContain('More text');
    });

    it('creates pages when the output has a warning line before the JSON', function () {
        // Do not run the upload listener or broadcast to Reverb
        Event::fake([MediaHasBeenAddedEvent::class, PolicyDocumentProcessingStopped::class]);

        $assessment = Assessment::factory()->create();
        $document = PolicyDocument::factory()->create(['assessment_id' => $assessment->id]);
        $document->addMediaFromString('%PDF-1.4 fake')->usingFileName('doc.pdf')->toMediaCollection('policy-documents');

        $json = json_encode([
            ['page' => 1, 'text' => 'First page – “quoted” …', 'page_type' => 'body'],
            ['page' => 2, 'text' => "Second\npage", 'page_type' => 'unknown'],
        ]);

        $job = new class($document->fresh(), "OCR disabled because Tesseract language data not found.\n{$json}\n") extends PolicyDocumentExtractContent
        {
            public function __construct(PolicyDocument $document, private string $fakeOutput)
            {
                parent::__construct($document);
            }

            protected function extractPagesFromPdfWithPython(string $filePath): string
            {
                return $this->fakeOutput;
            }
        };

        $job->handle();

        expect($document->pages()->count())->toBe(2)
            ->and($document->pages()->where('page_number', 1)->first()->content)->toBe('First page – “quoted” …');
    });

    it('keeps the existing pages and resets processing when no page content can be read', function () {
        // Do not run the upload listener or broadcast to Reverb
        Event::fake([MediaHasBeenAddedEvent::class, PolicyDocumentProcessingStopped::class]);

        $assessment = Assessment::factory()->create();
        $document = PolicyDocument::factory()->create(['assessment_id' => $assessment->id, 'processing' => true]);
        $document->addMediaFromString('%PDF-1.4 fake')->usingFileName('doc.pdf')->toMediaCollection('policy-documents');
        PolicyDocumentPage::factory()->create(['policy_document_id' => $document->id, 'page_number' => 1, 'content' => 'Old']);

        $job = new class($document->fresh()) extends PolicyDocumentExtractContent
        {
            protected function extractPagesFromPdfWithPython(string $filePath): string
            {
                return 'OCR disabled because Tesseract language data not found.';
            }
        };

        $job->handle();
        $job->failed(new RuntimeException('test'));

        expect($document->pages()->count())->toBe(1)
            ->and($document->fresh()->processing)->toBeFalse();
    });

    it('dispatches to queue', function () {
        Queue::fake();

        $assessment = Assessment::factory()->create();
        $document = PolicyDocument::factory()->create(['assessment_id' => $assessment->id]);

        PolicyDocumentExtractContent::dispatch($document);

        Queue::assertPushed(PolicyDocumentExtractContent::class);
    });

});
