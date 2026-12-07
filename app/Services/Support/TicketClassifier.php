<?php

namespace App\Services\Support;

/**
 * Picks the category of a support mail. Bound in AppServiceProvider from
 * config loopcast.support.classifier: rules (default) or ai (Claude Haiku, falls back to rules).
 */
interface TicketClassifier
{
    public function classify(string $subject, string $body): Classification;
}
