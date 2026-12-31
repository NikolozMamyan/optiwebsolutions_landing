<?php

namespace App\Service;

use Doctrine\DBAL\Connection;

/** Lecture des mesures de fréquentation, jour par jour (Europe/Paris). */
final class SiteStats
{
    public const PERIODS = [7 => '7 jours', 30 => '30 jours', 90 => '3 mois', 365 => '12 mois'];
    public const CHANNELS = ['search' => 'Moteurs de recherche', 'direct' => 'Accès direct', 'social' => 'Réseaux sociaux', 'assistant' => 'Assistants IA', 'referral' => 'Autres sites', 'campaign' => 'Campagnes'];
    public const DEVICES = ['desktop' => 'Ordinateur', 'mobile' => 'Téléphone', 'tablet' => 'Tablette'];
    private const DAYS = ['Lun', 'Mar', 'Mer', 'Jeu', 'Ven', 'Sam', 'Dim'];
    private const LONG_DAYS = ['lundi', 'mardi', 'mercredi', 'jeudi', 'vendredi', 'samedi', 'dimanche'];
    private const LEADS = "'request_sent', 'booking', 'whatsapp', 'phone', 'email'";

    private readonly \DateTimeImmutable $today;

    public function __construct(private readonly Connection $connection)
    {
        $this->today = new \DateTimeImmutable('today', new \DateTimeZone('Europe/Paris'));
    }

    /** Indicateurs de la période et de la période précédente de même durée. */
    public function overview(int $days): array
    {
        [$start, $end] = $this->range($days);
        [$previousStart, $previousEnd] = $this->range($days, 1);
        $current = $this->totals($start, $end);
        $previous = $this->totals($previousStart, $previousEnd);
        $growth = [];
        foreach ($current as $key => $value) $growth[$key] = $previous[$key] > 0 ? ($value - $previous[$key]) / $previous[$key] * 100 : null;

        return $current + ['growth' => $growth, 'hasPrevious' => $previous['visitors'] > 0];
    }

    /** Visiteurs et pages vues par jour, avec les visiteurs du même jour de la période précédente. Au-delà de 90 jours : par semaine. */
    public function series(int $days): array
    {
        [$start] = $this->range($days);
        [$previousStart] = $this->range($days, 1);
        $rows = $this->connection->fetchAllAssociativeIndexed("SELECT day, COUNT(DISTINCT visitor) AS visitors, SUM(kind = 'view') AS views FROM site_visit WHERE day >= ? GROUP BY day", [$previousStart]);
        $step = $days > 90 ? 7 : 1;
        $series = [];
        for ($index = 0; $index < $days; ++$index) {
            $day = new \DateTimeImmutable($start.' +'.$index.' days');
            $before = new \DateTimeImmutable($previousStart.' +'.$index.' days');
            $slot = intdiv($index, $step);
            $series[$slot] ??= ['day' => $day->format('Y-m-d'), 'label' => ($step > 1 ? 'Semaine du ' : self::DAYS[$day->format('N') - 1].' ').$day->format('d/m'), 'short' => $day->format('d/m'), 'visitors' => 0, 'views' => 0, 'previous' => 0];
            $series[$slot]['visitors'] += (int) ($rows[$day->format('Y-m-d')]['visitors'] ?? 0);
            $series[$slot]['views'] += (int) ($rows[$day->format('Y-m-d')]['views'] ?? 0);
            $series[$slot]['previous'] += (int) ($rows[$before->format('Y-m-d')]['visitors'] ?? 0);
        }

        return $series;
    }

    public function pages(int $days, int $limit = 10): array
    {
        return array_map(static fn (array $row): array => ['path' => $row['path'], 'views' => (int) $row['views'], 'visitors' => (int) $row['visitors'], 'seconds' => (int) $row['seconds']], $this->connection->fetchAllAssociative(
            "SELECT path, COUNT(*) AS views, COUNT(DISTINCT visitor) AS visitors, COALESCE(AVG(NULLIF(seconds, 0)), 0) AS seconds FROM site_visit WHERE day >= ? AND kind = 'view' GROUP BY path ORDER BY visitors DESC, views DESC, path LIMIT ".$limit, [$this->range($days)[0]]));
    }

    /** Répartition des visiteurs selon une colonne connue. @return array<array{key: string, label: string, visitors: int, share: float}> */
    public function split(string $column, int $days, int $limit = 8): array
    {
        if (!in_array($column, ['channel', 'referrer', 'campaign', 'device', 'browser', 'platform', 'locale'], true)) throw new \InvalidArgumentException('Répartition inconnue.');
        $rows = $this->connection->fetchAllKeyValue("SELECT $column, COUNT(DISTINCT visitor) AS visitors FROM site_visit WHERE day >= ? AND kind = 'view' AND $column IS NOT NULL GROUP BY $column ORDER BY visitors DESC, $column", [$this->range($days)[0]]);
        $total = array_sum($rows) ?: 1;
        $labels = ['channel' => self::CHANNELS, 'device' => self::DEVICES, 'locale' => ['fr' => 'Français', 'en' => 'Anglais']][$column] ?? [];

        return array_map(static fn (string $key, int $visitors): array => ['key' => $key, 'label' => $labels[$key] ?? $key, 'visitors' => $visitors, 'share' => $visitors / $total * 100], array_map('strval', array_slice(array_keys($rows), 0, $limit)), array_map('intval', array_slice(array_values($rows), 0, $limit)));
    }

    /** Actions de contact réalisées, y compris celles restées à zéro. */
    public function actions(int $days): array
    {
        $rows = $this->connection->fetchAllKeyValue("SELECT kind, COUNT(*) FROM site_visit WHERE day >= ? AND kind <> 'view' GROUP BY kind", [$this->range($days)[0]]);

        return array_map(static fn (string $key, string $label): array => ['key' => $key, 'label' => $label, 'count' => (int) ($rows[$key] ?? 0)], array_keys(VisitRecorder::ACTIONS), VisitRecorder::ACTIONS);
    }

    /** Visiteurs distincts à chaque étape, de l'arrivée à la prise de contact. */
    public function funnel(int $days): array
    {
        $row = $this->connection->fetchAssociative("SELECT COUNT(DISTINCT visitor) AS arrived,
            COUNT(DISTINCT CASE WHEN kind <> 'view' OR path LIKE '%/services/%' OR path LIKE '/etudes-de-cas%' OR path LIKE '/en/case-studies%' OR path IN ('/votre-projet', '/en/your-project', '/contact', '/en/contact') THEN visitor END) AS interested,
            COUNT(DISTINCT CASE WHEN kind <> 'view' OR path IN ('/votre-projet', '/en/your-project', '/contact', '/en/contact') THEN visitor END) AS contacting,
            COUNT(DISTINCT CASE WHEN kind IN (".self::LEADS.") THEN visitor END) AS leads FROM site_visit WHERE day >= ?", [$this->range($days)[0]]);

        return [
            ['label' => 'Arrivés sur le site', 'count' => (int) $row['arrived']],
            ['label' => 'Ont regardé une offre', 'count' => (int) $row['interested']],
            ['label' => 'Ont approché le contact', 'count' => (int) $row['contacting']],
            ['label' => 'Vous ont contacté', 'count' => (int) $row['leads']],
        ];
    }

    /** Pages vues par jour de semaine et par tranche de deux heures. @return array{rows: array, max: int, best: ?string} */
    public function rhythm(int $days): array
    {
        $rows = array_map(static fn (string $label): array => ['label' => $label, 'cells' => array_fill(0, 12, 0)], self::DAYS);
        foreach ($this->connection->fetchAllAssociative("SELECT day, hour, COUNT(*) AS views FROM site_visit WHERE day >= ? AND kind = 'view' GROUP BY day, hour", [$this->range($days)[0]]) as $row) {
            $rows[(int) (new \DateTimeImmutable($row['day']))->format('N') - 1]['cells'][intdiv((int) $row['hour'], 2)] += (int) $row['views'];
        }
        $max = max(array_map(static fn (array $row): int => max($row['cells']), $rows));
        $best = null;
        foreach ($rows as $day => $row) {
            $slot = array_search($max, $row['cells'], true);
            if ($max > 0 && $slot !== false) { $best = 'le '.self::LONG_DAYS[$day].' de '.($slot * 2).' h à '.($slot * 2 + 2).' h'; break; }
        }

        return ['rows' => $rows, 'max' => $max, 'best' => $best];
    }

    /** Personnes actives sur les cinq dernières minutes, et la page qu'elles lisent. */
    public function live(): array
    {
        $since = (new \DateTimeImmutable('-5 minutes', new \DateTimeZone('UTC')))->format('Y-m-d H:i:s');

        return $this->connection->fetchAllAssociative("SELECT v.path, v.device, v.channel FROM site_visit v JOIN (SELECT visitor, MAX(id) AS id FROM site_visit WHERE day >= ? AND visited_at >= ? GROUP BY visitor) latest ON latest.id = v.id ORDER BY v.id DESC LIMIT 8", [$this->today->modify('-1 day')->format('Y-m-d'), $since]);
    }

    public function hasData(): bool
    {
        return (bool) $this->connection->fetchOne('SELECT 1 FROM site_visit LIMIT 1');
    }

    private function totals(string $start, string $end): array
    {
        $row = $this->connection->fetchAssociative("SELECT COUNT(DISTINCT visitor) AS visitors, COALESCE(SUM(kind = 'view'), 0) AS views, COALESCE(SUM(seconds), 0) AS seconds, COUNT(DISTINCT CASE WHEN kind IN (".self::LEADS.") THEN visitor END) AS leads FROM site_visit WHERE day BETWEEN ? AND ?", [$start, $end]);
        $visitors = (int) $row['visitors'];

        return ['visitors' => $visitors, 'views' => (int) $row['views'], 'duration' => $visitors ? (int) round($row['seconds'] / $visitors) : 0, 'leads' => (int) $row['leads'], 'rate' => $visitors ? $row['leads'] / $visitors * 100 : 0.0];
    }

    /** @return array{string, string} premier et dernier jour inclus */
    private function range(int $days, int $back = 0): array
    {
        $end = $this->today->modify('-'.($days * $back).' days');

        return [$end->modify('-'.($days - 1).' days')->format('Y-m-d'), $end->format('Y-m-d')];
    }
}
