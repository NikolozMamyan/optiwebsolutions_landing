<?php

namespace App\Service;

use App\Repository\ProjectVisitRepository;
use App\Repository\SiteVisitRepository;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Exception\ExceptionInterface as RoutingException;
use Symfony\Component\Routing\RouterInterface;
use Symfony\Contracts\Cache\CacheInterface;
use Symfony\Contracts\Cache\ItemInterface;

/** Mesure de fréquentation du site public, sans cookie et sans conserver d'adresse IP. */
final class VisitRecorder
{
    public const ACTIONS = ['contact_open' => 'Formulaire ouvert', 'request_sent' => 'Demande envoyée', 'booking' => 'Rendez-vous réservé', 'whatsapp' => 'Clic WhatsApp', 'phone' => 'Clic téléphone', 'email' => 'Clic e-mail'];

    private const SEARCH = '/(^|\.)(google\.[a-z.]+|bing\.com|duckduckgo\.com|qwant\.com|ecosia\.org|yahoo\.[a-z.]+|search\.brave\.com|yandex\.[a-z.]+|startpage\.com|lilo\.org)$/';
    private const SOCIAL = '/(^|\.)(linkedin\.com|lnkd\.in|facebook\.com|instagram\.com|t\.co|x\.com|twitter\.com|youtube\.com|tiktok\.com|reddit\.com|pinterest\.[a-z.]+|whatsapp\.com|threads\.net|bsky\.app)$/';
    private const ASSISTANT = '/(^|\.)(chatgpt\.com|chat\.openai\.com|openai\.com|perplexity\.ai|claude\.ai|gemini\.google\.com|copilot\.microsoft\.com|chat\.mistral\.ai|mistral\.ai|deepseek\.com|you\.com|grok\.com)$/';

    public function __construct(
        private readonly SiteVisitRepository $visits,
        private readonly RouterInterface $router,
        private readonly CacheInterface $cache,
    ) {
    }

    public function record(Request $request): void
    {
        $agent = (string) $request->headers->get('User-Agent');
        $input = $request->request;
        $key = $input->getString('k');
        if ($agent === '' || preg_match(ProjectVisitRepository::BOTS, $agent) || !preg_match('/^[a-f0-9]{16}$/D', $key)) return;
        if ($input->has('t')) {
            $this->visits->extend($key, max(0, min(1800, $input->getInt('t'))));

            return;
        }

        $kind = $input->getString('e', 'view');
        $path = $this->publicPath($input->getString('p'));
        if ($path === null || ($kind !== 'view' && !isset(self::ACTIONS[$kind]))) return;
        $now = new \DateTimeImmutable('now', new \DateTimeZone('Europe/Paris'));
        [$channel, $referrer, $campaign] = $kind === 'view' ? $this->source($input->getString('r'), $input->getString('us'), $input->getString('um'), $input->getString('uc'), $request->getHost()) : [null, null, null];
        $this->visits->add([
            'view_key' => $key, 'visitor' => $this->fingerprint($request->getClientIp() ?? '', $agent, $now),
            'day' => $now->format('Y-m-d'), 'hour' => (int) $now->format('G'), 'visited_at' => $now->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s'),
            'kind' => $kind, 'path' => $path, 'channel' => $channel, 'referrer' => $referrer, 'campaign' => $campaign,
            'device' => self::device($agent), 'browser' => self::browser($agent), 'platform' => self::platform($agent),
            'locale' => preg_match('#^/en(/|$)#', $path) ? 'en' : 'fr', 'seconds' => 0,
        ]);
        if (random_int(1, 400) === 1) $this->visits->purge();
    }

    /** Seules les pages publiques existantes sont comptées : ni backoffice, ni maquettes, ni adresses inventées. */
    private function publicPath(string $path): ?string
    {
        if ($path === '' || $path[0] !== '/' || strlen($path) > 190) return null;
        $context = $this->router->getContext();
        $method = $context->getMethod();
        try {
            $context->setMethod('GET');

            return str_starts_with($this->router->match(rawurldecode($path))['_route'] ?? '', 'app_') ? $path : null;
        } catch (RoutingException) {
            return null;
        } finally {
            $context->setMethod($method);
        }
    }

    /** @return array{?string, ?string, ?string} canal, site d'origine, campagne */
    private function source(string $referrer, string $source, string $medium, string $campaign, string $ownHost): array
    {
        $clean = static fn (string $value): string => mb_substr(trim((string) preg_replace('/[^\p{L}\p{N} ._\-+]/u', '', $value)), 0, 55);
        $host = strtolower((string) parse_url($referrer, PHP_URL_HOST));
        $host = mb_substr(preg_replace('/^www\./', '', $host), 0, 120);
        $tag = strtolower($clean($source));
        if (preg_match(self::ASSISTANT, $host) || preg_match(self::ASSISTANT, $tag)) return ['assistant', $host ?: $tag, null];
        if ($tag !== '') return ['campaign', $host ?: null, implode(' / ', array_filter([$tag, $clean($medium), $clean($campaign)])) ?: null];
        if ($host === '') return ['direct', null, null];
        if ($host === preg_replace('/^www\./', '', strtolower($ownHost))) return [null, null, null];

        return [match (1) { preg_match(self::SEARCH, $host) => 'search', preg_match(self::SOCIAL, $host) => 'social', default => 'referral' }, $host, null];
    }

    private function fingerprint(string $ip, string $agent, \DateTimeImmutable $now): string
    {
        $salt = $this->cache->get('site_visit_salt_'.$now->format('Ymd'), function (ItemInterface $item) use ($now): string {
            $item->expiresAfter(86400);
            $this->cache->delete('site_visit_salt_'.$now->modify('-1 day')->format('Ymd'));

            return bin2hex(random_bytes(32));
        });

        return substr(hash_hmac('sha256', $ip."\n".$agent, $salt), 0, 16);
    }

    private static function device(string $agent): string
    {
        return match (true) {
            (bool) preg_match('/iPad|Tablet|Android(?!.*Mobile)/i', $agent) => 'tablet',
            (bool) preg_match('/Mobile|iPhone|Android/i', $agent) => 'mobile',
            default => 'desktop',
        };
    }

    private static function browser(string $agent): string
    {
        return match (true) {
            str_contains($agent, 'Edg') => 'Edge', str_contains($agent, 'OPR/') => 'Opera', str_contains($agent, 'SamsungBrowser') => 'Samsung',
            (bool) preg_match('/Firefox|FxiOS/', $agent) => 'Firefox', (bool) preg_match('/Chrome|CriOS/', $agent) => 'Chrome', str_contains($agent, 'Safari/') => 'Safari', default => 'Autre',
        };
    }

    private static function platform(string $agent): string
    {
        return match (true) {
            (bool) preg_match('/iPhone|iPad/', $agent) => 'iOS', str_contains($agent, 'Android') => 'Android', str_contains($agent, 'Windows') => 'Windows',
            str_contains($agent, 'Mac OS') => 'macOS', str_contains($agent, 'Linux') => 'Linux', default => 'Autre',
        };
    }
}
