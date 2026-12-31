<?php

namespace App\Twig;

use App\Repository\InvoiceRepository;
use App\Repository\ProspectRepository;
use Twig\Extension\AbstractExtension;
use Twig\TwigFilter;
use Twig\TwigFunction;

final class AdminExtension extends AbstractExtension
{
    private const DAYS = ['dimanche', 'lundi', 'mardi', 'mercredi', 'jeudi', 'vendredi', 'samedi'];
    private const MONTHS = ['janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre'];

    public function __construct(private readonly InvoiceRepository $invoices, private readonly ProspectRepository $prospects)
    {
    }

    public function getFunctions(): array
    {
        return [new TwigFunction('admin_badges', fn (): array => [
            'admin_prospects' => $this->prospects->count(['status' => 'new']),
            'admin_invoice_index' => $this->invoices->countLate(),
        ])];
    }

    public function getFilters(): array
    {
        return [
            // « jeudi 31 décembre », sans dépendre de l'extension intl du serveur.
            new TwigFilter('day_fr', static fn (\DateTimeInterface $date): string => self::DAYS[(int) $date->format('w')].' '.$date->format('j').' '.self::MONTHS[(int) $date->format('n') - 1]),
            new TwigFilter('duration_fr', static fn (int $seconds): string => $seconds < 60 ? $seconds.' s' : intdiv($seconds, 60).' min'.($seconds % 60 ? ' '.sprintf('%02d', $seconds % 60) : '')),
        ];
    }
}
