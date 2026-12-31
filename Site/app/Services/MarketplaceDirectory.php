<?php

namespace App\Services;

use App\Models\Marketplace;
use Illuminate\Database\Eloquent\Collection;

class MarketplaceDirectory
{
    /** @var Collection<string, Marketplace> */
    public readonly Collection $entries;

    /** @var array<string, string> */
    private array $codesByHost = [];

    public function __construct()
    {
        $this->entries = Marketplace::with('domains')->orderBy('title')->get()->keyBy('code');

        foreach ($this->entries as $marketplace) {
            foreach ($marketplace->domains as $domain) {
                $this->codesByHost[$domain->host] = $marketplace->code;
            }
        }
    }

    public function codeForUrl(string $url): ?string
    {
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));

        return $this->codesByHost[$host] ?? null;
    }

    public function label(string $code, bool $short = false): ?string
    {
        $entry = $this->entries->get($code);

        return ($short ? $entry?->short_title : null) ?? $entry?->title;
    }
}
