<?php

namespace App\Listeners;

use App\Jobs\PolicyDocumentAutoSearch;
use App\Jobs\PolicyDocumentExtractContent;
use App\Models\PolicyDocument;
use Spatie\MediaLibrary\MediaCollections\Events\MediaHasBeenAddedEvent;

class NewPolicyDocumentUploaded
{
    /**
     * Handle the event.
     */
    public function handle(MediaHasBeenAddedEvent $event): void
    {

        // Spatie media library doesn't have returns statements for model relation property, so ignore error
        /** phpstan-ignore */
        $policyDocument = $event->media->model;

        // only operate on PolicyDocument models
        if (! $policyDocument instanceof PolicyDocument) {
            return;
        }

        // The build stage of an import reads the PDF itself and must not start the automatic search on a document
        // that is already coded (spec 6.4). The search stays available through "run automatic search".
        if ($policyDocument->import_id !== null) {
            return;
        }

        $policyDocument->processing();

        // Dispatch job to extract content
        PolicyDocumentExtractContent::dispatch($policyDocument)
            ->chain([
                new PolicyDocumentAutoSearch($policyDocument),
            ]);
    }
}
