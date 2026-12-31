<?php

namespace App\Service;

use Doctrine\ORM\EntityManagerInterface;

/** Chiffre d'affaires (HT) calculé à partir des factures et devis complets, par date d'émission (Europe/Paris). */
final class RevenueStats
{
    public const MONTHS = ['Janv.', 'Févr.', 'Mars', 'Avr.', 'Mai', 'Juin', 'Juil.', 'Août', 'Sept.', 'Oct.', 'Nov.', 'Déc.'];

    private ?array $rows = null;
    private readonly \DateTimeZone $zone;

    public function __construct(private readonly EntityManagerInterface $manager)
    {
        $this->zone = new \DateTimeZone('Europe/Paris');
    }

    public function now(): \DateTimeImmutable
    {
        return new \DateTimeImmutable('now', $this->zone);
    }

    /** @return int[] années disponibles, la plus récente d'abord (l'année en cours est toujours présente) */
    public function years(): array
    {
        $years = array_unique([(int) $this->now()->format('Y'), ...array_column($this->rows(), 'year')]);
        rsort($years);

        return $years;
    }

    /** Détail mensuel d'une année : facturé (encaissé + en attente), devis, nombre de factures, et facturé N-1. */
    public function months(int $year): array
    {
        $months = [];
        foreach (self::MONTHS as $index => $label) {
            $months[$index + 1] = ['month' => $index + 1, 'label' => $label, 'paid' => 0.0, 'pending' => 0.0, 'invoiced' => 0.0, 'quotes' => 0.0, 'count' => 0, 'previous' => 0.0];
        }
        foreach ($this->rows() as $row) {
            if ($row['year'] === $year - 1 && $row['type'] === 'invoice') $months[$row['month']]['previous'] += $row['total'];
            if ($row['year'] !== $year) continue;
            $month = &$months[$row['month']];
            if ($row['type'] === 'quote') {
                $month['quotes'] += $row['total'];
            } else {
                $month[$row['paid'] ? 'paid' : 'pending'] += $row['total'];
                $month['invoiced'] += $row['total'];
                ++$month['count'];
            }
            unset($month);
        }

        return array_values($months);
    }

    /** Totaux par année, de la plus ancienne à la plus récente. */
    public function yearly(): array
    {
        $years = [];
        foreach (array_reverse($this->years()) as $year) {
            $years[$year] = ['year' => $year, 'label' => (string) $year, 'paid' => 0.0, 'pending' => 0.0, 'invoiced' => 0.0, 'quotes' => 0.0, 'count' => 0];
        }
        foreach ($this->rows() as $row) {
            $item = &$years[$row['year']];
            if ($row['type'] === 'quote') {
                $item['quotes'] += $row['total'];
            } else {
                $item[$row['paid'] ? 'paid' : 'pending'] += $row['total'];
                $item['invoiced'] += $row['total'];
                ++$item['count'];
            }
            unset($item);
        }

        return array_values($years);
    }

    /** Indicateurs d'une année ; pour l'année en cours, la comparaison N-1 porte sur la même période. */
    public function summary(int $year): array
    {
        $now = $this->now();
        $current = $year === (int) $now->format('Y');
        $limit = $current ? [(int) $now->format('n'), (int) $now->format('j')] : [12, 31];
        $invoiced = $paid = $quotes = $previous = 0.0;
        $count = 0;
        $clients = [];
        foreach ($this->rows() as $row) {
            if ($row['type'] === 'invoice' && $row['year'] === $year - 1 && [$row['month'], $row['day']] <= $limit) $previous += $row['total'];
            if ($row['year'] !== $year) continue;
            if ($row['type'] === 'quote') {
                $quotes += $row['total'];
                continue;
            }
            $invoiced += $row['total'];
            $paid += $row['paid'] ? $row['total'] : 0;
            ++$count;
            $clients[$row['client'] ?? 'Client non renseigné'] = ($clients[$row['client'] ?? 'Client non renseigné'] ?? 0) + $row['total'];
        }
        arsort($clients);
        $best = null;
        foreach ($this->months($year) as $month) {
            if ($month['invoiced'] > 0 && (!$best || $month['invoiced'] > $best['invoiced'])) $best = $month;
        }
        $elapsed = $current ? ((int) $now->format('z') + 1) / ((int) $now->format('L') ? 366 : 365) : 1;

        return [
            'year' => $year, 'current' => $current, 'invoiced' => $invoiced, 'paid' => $paid, 'pending' => $invoiced - $paid,
            'quotes' => $quotes, 'count' => $count, 'average' => $count ? $invoiced / $count : 0, 'previous' => $previous,
            'growth' => $previous > 0 ? ($invoiced - $previous) / $previous * 100 : null, 'best' => $best,
            'projection' => $current && $elapsed > 0.05 ? $invoiced / $elapsed : null,
            'clients' => array_map(fn ($name, $total) => ['name' => $name, 'total' => $total, 'share' => $invoiced > 0 ? $total / $invoiced * 100 : 0], array_keys(array_slice($clients, 0, 5, true)), array_slice($clients, 0, 5, true)),
        ];
    }

    /** Les 12 derniers mois glissants, du plus ancien au mois en cours. */
    public function lastMonths(int $count = 12): array
    {
        $start = $this->now()->modify('first day of this month')->setTime(0, 0)->modify('-'.($count - 1).' months');
        $months = [];
        for ($index = 0; $index < $count; ++$index) {
            $date = $start->modify("+$index months");
            $months[$date->format('Y-n')] = ['label' => self::MONTHS[(int) $date->format('n') - 1].' '.$date->format('y'), 'paid' => 0.0, 'pending' => 0.0, 'invoiced' => 0.0, 'quotes' => 0.0];
        }
        foreach ($this->rows() as $row) {
            $key = $row['year'].'-'.$row['month'];
            if (!isset($months[$key])) continue;
            if ($row['type'] === 'quote') {
                $months[$key]['quotes'] += $row['total'];
            } else {
                $months[$key][$row['paid'] ? 'paid' : 'pending'] += $row['total'];
                $months[$key]['invoiced'] += $row['total'];
            }
        }

        return array_values($months);
    }

    /** Factures non encaissées (non payées ou statut inconnu), les plus anciennes d'abord. */
    public function unpaid(): array
    {
        $now = $this->now();
        $rows = array_values(array_filter($this->rows(), fn (array $row) => $row['type'] === 'invoice' && !$row['paid']));
        usort($rows, fn (array $a, array $b) => $a['date'] <=> $b['date']);

        return array_map(fn (array $row) => $row + ['age' => (int) $row['date']->diff($now)->format('%a')], $rows);
    }

    /** Montants réellement encaissés dans l'année, par trimestre et selon la date de paiement. */
    public function receipts(int $year): array
    {
        $quarters = array_fill(1, 4, 0.0);
        $undated = 0;
        foreach ($this->rows() as $row) {
            if ($row['type'] !== 'invoice' || !$row['paid']) continue;
            if (!$row['paidAt']) $undated += $row['year'] === $year ? 1 : 0;
            elseif ((int) $row['paidAt']->format('Y') === $year) $quarters[intdiv((int) $row['paidAt']->format('n') - 1, 3) + 1] += $row['total'];
        }

        return ['quarters' => $quarters, 'total' => array_sum($quarters), 'undated' => $undated];
    }

    /** Devis émis, factures émises et encaissements depuis une date. */
    public function flow(\DateTimeImmutable $since): array
    {
        $flow = ['quotes' => 0, 'quotesTotal' => 0.0, 'invoices' => 0, 'invoicesTotal' => 0.0, 'payments' => 0, 'paymentsTotal' => 0.0];
        foreach ($this->rows() as $row) {
            if ($row['date'] >= $since) {
                $key = $row['type'] === 'quote' ? 'quotes' : 'invoices';
                ++$flow[$key];
                $flow[$key.'Total'] += $row['total'];
            }
            if ($row['paid'] && $row['paidAt'] && $row['paidAt']->format('Y-m-d') >= $since->format('Y-m-d')) {
                ++$flow['payments'];
                $flow['paymentsTotal'] += $row['total'];
            }
        }

        return $flow;
    }

    private function rows(): array
    {
        if ($this->rows !== null) return $this->rows;
        $result = $this->manager->createQuery('SELECT i.id, i.number, i.type, i.clientName, i.total, i.paid, i.paidAt, i.createdAt FROM App\Entity\Invoice i WHERE i.total IS NOT NULL')->getArrayResult();

        return $this->rows = array_map(function (array $row): array {
            $date = $row['createdAt']->setTimezone($this->zone);

            return [
                'id' => $row['id'], 'number' => $row['number'], 'type' => $row['type'], 'client' => $row['clientName'], 'total' => (float) $row['total'],
                'paid' => $row['paid'] === true, 'unknown' => $row['paid'] === null, 'paidAt' => $row['paidAt'], 'date' => $date,
                'year' => (int) $date->format('Y'), 'month' => (int) $date->format('n'), 'day' => (int) $date->format('j'),
            ];
        }, $result);
    }
}
