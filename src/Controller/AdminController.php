<?php

namespace App\Controller;

use App\Entity\Invoice;
use App\Repository\InvoiceRepository;
use App\Repository\ProjectRepository;
use App\Repository\ProspectRepository;
use App\Service\CsvExport;
use App\Service\InvoiceService;
use App\Service\RevenueStats;
use App\Service\SiteStats;
use App\Service\TodoList;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Authentication\AuthenticationUtils;

final class AdminController extends AbstractController
{
    #[Route('/admin/login', name: 'admin_login', methods: ['GET', 'POST'])]
    public function login(AuthenticationUtils $authentication): Response
    {
        if ($this->isGranted('ROLE_ADMIN')) return $this->redirectToRoute('admin_dashboard');

        return $this->render('admin/login.html.twig', ['error' => $authentication->getLastAuthenticationError(), 'email' => $authentication->getLastUsername()]);
    }

    #[Route('/admin/logout', name: 'admin_logout', methods: ['POST'])]
    public function logout(): never
    {
        throw new \LogicException('Handled by the security firewall.');
    }

    #[Route('/admin', name: 'admin_dashboard', methods: ['GET'])]
    public function dashboard(ProspectRepository $prospects, ProjectRepository $projects, InvoiceRepository $invoices, RevenueStats $stats, SiteStats $site, TodoList $todo): Response
    {
        $today = (new \DateTimeImmutable('today', new \DateTimeZone('Europe/Paris')))->setTimezone(new \DateTimeZone('UTC'));
        $now = $stats->now();
        $months = $stats->lastMonths();
        [$previousMonth, $currentMonth] = array_slice($months, -2);
        $unpaid = $stats->unpaid();

        return $this->render('admin/dashboard.html.twig', [
            'total' => $prospects->count([]), 'today' => $prospects->countSince($today), 'weekProspects' => $prospects->countSince($today->modify('-6 days')),
            'prospects' => $prospects->page(1),
            'summary' => $stats->summary((int) $now->format('Y')), 'months' => $months, 'currentMonth' => $currentMonth, 'previousMonth' => $previousMonth,
            'monthGrowth' => $previousMonth['invoiced'] > 0 ? ($currentMonth['invoiced'] - $previousMonth['invoiced']) / $previousMonth['invoiced'] * 100 : null,
            'unpaid' => $unpaid, 'unpaidTotal' => array_sum(array_column($unpaid, 'total')), 'overdue' => array_values(array_filter($unpaid, fn (array $row) => $row['age'] > 30)),
            'incomplete' => $invoices->count(['total' => null]), 'projectCount' => $projects->count([]), 'recentProjects' => array_slice($projects->search(''), 0, 4),
            'now' => $now, 'todo' => $todo->items(), 'site' => $site->overview(30), 'visits' => $site->series(30), 'flow' => $stats->flow($now->modify('-30 days')) + ['prospects' => $prospects->countSince($today->modify('-29 days'))],
            'dayProgress' => ((int) $now->format('j')) / ((int) $now->format('t')),
        ]);
    }

    #[Route('/admin/chiffre-affaires', name: 'admin_revenue', methods: ['GET'])]
    public function revenue(Request $request, RevenueStats $stats): Response
    {
        $years = $stats->years();
        $year = in_array($request->query->getInt('annee'), $years, true) ? $request->query->getInt('annee') : $years[0];
        $view = $request->query->getString('vue') === 'annees' ? 'annees' : 'mois';
        $series = $view === 'annees' ? $stats->yearly() : $stats->months($year);

        return $this->render('admin/revenue.html.twig', ['years' => $years, 'year' => $year, 'view' => $view, 'series' => $series, 'summary' => $stats->summary($year), 'months' => $stats->months($year), 'receipts' => $stats->receipts($year)]);
    }

    /** Registre des encaissements d'une année, dans l'ordre des paiements. */
    #[Route('/admin/chiffre-affaires/recettes.csv', name: 'admin_revenue_receipts', methods: ['GET'])]
    public function receipts(Request $request, RevenueStats $stats, InvoiceRepository $invoices, CsvExport $csv): Response
    {
        $year = $request->query->getInt('annee', (int) $stats->now()->format('Y'));
        if ($year < 2000 || $year > 2100) throw $this->createNotFoundException();
        $rows = array_map(static fn (Invoice $invoice): array => [
            $invoice->getPaidAt()->format('d/m/Y'), $invoice->getNumber(), $invoice->getClientName(), mb_strimwidth(trim(strtok($invoice->getItems()[0]['description'] ?? '', "\r\n") ?: ''), 0, 120, '…'),
            (float) $invoice->getTotal(), InvoiceService::BANK_ACCOUNTS[$invoice->getBankAccount()]['label'] ?? null,
        ], $invoices->receipts($year));

        return $csv->response('recettes-'.$year.'.csv', ['Encaissée le', 'Facture', 'Client', 'Nature', 'Montant (€)', 'Compte'], $rows);
    }
}
