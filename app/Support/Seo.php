<?php

namespace App\Support;

use Illuminate\Support\Str;

class Seo
{
    public const LANDING_PAGES = [
        'index' => ['Drachenstein – Fantasy-Forenrollenspiel und Mikronation', 'Drachenstein ist ein deutschsprachiges Fantasy-Forenrollenspiel und eine Mikronation. Erschaffe Deinen Charakter und gestalte das Kaiserreich mit.'],
        'register' => ['Mitspielen | Kaiserreich Drachenstein', 'Lerne an einer kurzen Szene, wie das schriftliche Rollenspiel in Drachenstein funktioniert, und beginne die Anmeldung für Deinen ersten Charakter.'],
        'board' => ['Forum | Kaiserreich Drachenstein', 'Lies gemeinsam geschriebene Szenen und Diskussionen aus dem Kaiserreich Drachenstein und durchsuche das Forum nach Themen und Beiträgen.'],
        'encyclopedia' => ['Kompendium | Kaiserreich Drachenstein', 'Entdecke Völker, Geschichte, Kultur, Provinzen und Staatsaufbau im Kompendium des Kaiserreichs Drachenstein.'],
        'territory' => ['Atlas | Kaiserreich Drachenstein', 'Erkunde die sieben Provinzen des Kaiserreichs Drachenstein und ihre Fürstentümer, Städte und Landschaften im Atlas.'],
        'dictionary' => ['Diktionar | Kaiserreich Drachenstein', 'Schlage Wörter und ihre Übersetzungen im Diktionar der drakischen Sprache des Kaiserreichs Drachenstein nach.'],
        'calendar' => ['Kalendarium | Kaiserreich Drachenstein', 'Entdecke die Zeitrechnung und das Kalendarium des Kaiserreichs Drachenstein.'],
        'static.help' => ['Hilfe | Kaiserreich Drachenstein', 'Erfahre, wie Charaktere, Beiträge und gemeinsames Schreiben im Kaiserreich Drachenstein funktionieren.'],
    ];

    public static function url(string $route, mixed $parameters = []): string
    {
        return rtrim(config('app.url'), '/') . route($route, $parameters, absolute: false);
    }

    public static function websiteSchema(): array
    {
        return [
            '@context' => 'https://schema.org',
            '@type' => 'WebSite',
            'name' => config('app.name'),
            'alternateName' => 'Drachenstein',
            'url' => self::url('index'),
            'inLanguage' => 'de',
        ];
    }

    public static function indexingEnabled(): bool
    {
        return app()->isProduction() && config('seo.indexable');
    }

    public static function threadUrl(int $id, int $page = 1): string
    {
        return self::url('thread.view', ['thread' => $id, 'page' => $page > 1 ? $page : null]);
    }

    public static function descriptionFromHtml(string $html, string $fallback): string
    {
        $text = html_entity_decode(preg_replace('/<[^>]+>/', ' ', $html), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = Str::squish($text);

        return $text === '' ? $fallback : Str::limit($text, 165, '…', preserveWords: true);
    }
}
