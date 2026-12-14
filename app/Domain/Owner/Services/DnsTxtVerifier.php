<?php

namespace App\Domain\Owner\Services;

use App\Domain\Owner\Data\VerificationResult;
use App\Domain\Owner\Models\ProductClaim;

final class DnsTxtVerifier
{
    public function __construct(private readonly DnsTxtResolver $resolver) {}

    public function verify(ProductClaim $claim): VerificationResult
    {
        $expected = $claim->expectedDnsValue();

        foreach ([$claim->domain, '_aidirectory.'.$claim->domain] as $host) {
            foreach ($this->resolver->lookupTxt($host) as $txt) {
                if (trim($txt) === $expected || str_contains($txt, $expected)) {
                    return VerificationResult::ok();
                }
            }
        }

        return VerificationResult::fail('DNS TXT record matching '.$expected.' was not found on '.$claim->domain.'.');
    }
}
