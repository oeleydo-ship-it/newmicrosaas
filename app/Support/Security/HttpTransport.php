<?php

namespace App\Support\Security;

/**
 * Performs exactly ONE HTTP request, never following redirects, connecting only to $request->pinnedIp.
 * Deliberately dumb: all policy (status, content-type, size, redirects) lives in SafeFetcher, which steers the transport
 * through the two callbacks.
 */
interface HttpTransport
{
    /**
     * @param  callable(int, array<string,string>): ?bool  $onHeaders  status + lowercased header map; return false to skip the body
     * @param  callable(string): ?bool  $onChunk  decoded body bytes; return false to abort the transfer
     *
     * @throws FetchFailedException on network failure or timeout
     */
    public function send(TransportRequest $request, callable $onHeaders, callable $onChunk): TransportResult;
}
