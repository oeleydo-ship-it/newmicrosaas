<?php

namespace App\Domain\Content\Automation\Ai;

interface Provider
{
    /** @throws AiException */
    public function text(AiRequest $request, string $apiKey): AiResponse;

    /** @throws AiException */
    public function image(string $model, string $prompt, string $apiKey): AiResponse;
}
