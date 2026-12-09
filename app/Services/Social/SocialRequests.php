<?php

namespace App\Services\Social;

use App\Jobs\DeliverOutboxEvents;
use App\Models\AutomationEvent;
use App\Models\Video;
use App\Services\Automation\Outbox;

/**
 * A new lesson in the panel -> the `video.uploaded` event -> n8n workflow 4 asks for the drafts.
 * Only lessons added in the panel: the catalogue import of the old videos sends nothing.
 */
final class SocialRequests
{
    public function __construct(private readonly Outbox $outbox) {}

    public function request(Video $video): AutomationEvent
    {
        $event = $this->outbox->record('video.uploaded', $video);
        DeliverOutboxEvents::dispatchAfterResponse();

        return $event;
    }
}
