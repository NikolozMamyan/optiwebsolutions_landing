<?php

namespace App\Service;

final class ServiceContent
{
    // "brief" is the project type preselected on the project page.
    private const SERVICES = [
        'excel' => [
            'key' => 'service.excel', 'visual' => 'excel', 'brief' => 'app',
            'slugs' => ['fr' => 'remplacer-excel-application-sur-mesure', 'en' => 'replace-excel-custom-application'],
            'cover' => 'blog/remplacer-excel-application-metier.webp', 'width' => 1536, 'height' => 1024,
            'article_ids' => ['excel', 'application', 'b2b'], 'case_ids' => ['consultants', 'mykeynest'],
        ],
        'symfony' => [
            'key' => 'service.symfony', 'visual' => 'symfony', 'brief' => 'app',
            'slugs' => ['fr' => 'developpement-symfony-sur-mesure', 'en' => 'custom-symfony-development'],
            'cover' => 'projects/les-consultants-dashboard.webp', 'width' => 1889, 'height' => 887,
            'article_ids' => ['application', 'excel', 'learning'], 'case_ids' => ['consultants', 'mykeynest'],
        ],
        'portal' => [
            'key' => 'service.portal', 'visual' => 'portal', 'brief' => 'portal',
            'slugs' => ['fr' => 'creation-espace-client-portail-b2b', 'en' => 'client-portal-b2b-development'],
            'cover' => 'blog/catalogue-b2b-commandes-devis.webp', 'width' => 1536, 'height' => 1024,
            'article_ids' => ['b2b', 'application', 'learning'], 'case_ids' => ['consultants', 'catalogue'],
        ],
        'saas' => [
            'key' => 'service.saas', 'visual' => 'saas', 'brief' => 'saas',
            'slugs' => ['fr' => 'creation-application-web-saas', 'en' => 'web-application-saas-development'],
            'cover' => 'projects/mykeynest-dashboard.webp', 'width' => 1800, 'height' => 1125,
            'article_ids' => ['application', 'b2b', 'agents'], 'case_ids' => ['mykeynest', 'consultants'],
        ],
        'website' => [
            'key' => 'service.website', 'visual' => 'website', 'brief' => 'site',
            'slugs' => ['fr' => 'creation-site-web-strasbourg', 'en' => 'website-development-strasbourg'],
            'cover' => 'projects/lnstrade.webp', 'width' => 1440, 'height' => 960,
            'article_ids' => ['website', 'budget', 'wordpress_symfony'], 'case_ids' => ['lnstrade', 'ultrapop', 'catalogue'],
        ],
        'automation' => [
            'key' => 'service.automation', 'visual' => 'automation', 'brief' => 'automation',
            'slugs' => ['fr' => 'automatisation-ia-entreprise', 'en' => 'business-automation-ai'],
            'cover' => 'blog/agents-ia-entreprise.webp', 'width' => 1536, 'height' => 1024,
            'article_ids' => ['agents', 'excel', 'application'], 'case_ids' => [],
        ],
        'takeover' => [
            'key' => 'service.takeover', 'visual' => 'takeover', 'brief' => 'takeover',
            'slugs' => ['fr' => 'reprise-application-php-symfony', 'en' => 'php-symfony-application-takeover'],
            'cover' => 'blog/refonte-site-internet-seo.webp', 'width' => 1536, 'height' => 1024,
            'article_ids' => ['redesign', 'application', 'managed'], 'case_ids' => [],
        ],
        'managed' => [
            'key' => 'service.managed', 'visual' => 'managed', 'brief' => 'unsure',
            'slugs' => ['fr' => 'infogerance-maintenance-informatique', 'en' => 'managed-it-website-maintenance'],
            'cover' => 'blog/infogerance-tpe-pme-strasbourg.webp', 'width' => 1536, 'height' => 1024,
            'article_ids' => ['managed', 'redesign', 'application'], 'case_ids' => [],
        ],
    ];

    public function all(): array
    {
        return self::SERVICES;
    }

    public function find(string $slug, string $locale): ?array
    {
        foreach (self::SERVICES as $service) {
            if ($service['slugs'][$locale] === $slug) {
                return $service;
            }
        }

        return null;
    }
}
