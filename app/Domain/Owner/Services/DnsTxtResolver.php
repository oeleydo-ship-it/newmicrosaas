<?php

namespace App\Domain\Owner\Services;

interface DnsTxtResolver
{
    /** @return list<string> */
    public function lookupTxt(string $host): array;
}
