<?php

namespace App\Http\Controllers;

use App\Repositories\SitemapRepository;
use App\Support\Seo;
use Illuminate\Http\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use XMLWriter;

class SitemapController
{
    public function robots(): Response
    {
        $robots = "User-agent: *\nDisallow:\n";
        if (Seo::indexingEnabled()) {
            $robots .= 'Sitemap: '.Seo::url('seo.sitemap')."\n";
        }

        return response($robots, 200, ['Content-Type' => 'text/plain; charset=UTF-8']);
    }

    public function sitemap(SitemapRepository $repository): StreamedResponse
    {
        return response()->stream(function () use ($repository) {
            $xml = new XMLWriter;
            $xml->openMemory();
            $xml->startDocument('1.0', 'UTF-8');
            $xml->startElement('urlset');
            $xml->writeAttribute('xmlns', 'http://www.sitemaps.org/schemas/sitemap/0.9');

            foreach ($repository->urls() as $url) {
                $xml->startElement('url');
                $xml->writeElement('loc', $url);
                $xml->endElement();
                echo $xml->outputMemory();
            }

            $xml->endElement();
            $xml->endDocument();
            echo $xml->outputMemory();
        }, 200, ['Content-Type' => 'application/xml; charset=UTF-8']);
    }
}
