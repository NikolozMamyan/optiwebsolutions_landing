<?php

namespace App\Controller;

use App\Repository\InvoiceRepository;
use App\Repository\ProjectRepository;
use App\Repository\ProspectRepository;
use App\Service\RevenueStats;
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
    public function dashboard(ProspectRepository $prospects, ProjectRepository $projects, InvoiceRepository $invoices, RevenueStats $stats): Response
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

        return $this->render('admin/revenue.html.twig', ['years' => $years, 'year' => $year, 'view' => $view, 'series' => $series, 'summary' => $stats->summary($year), 'months' => $stats->months($year)]);
    }

    #[Route('/admin/prospects', name: 'admin_prospects', methods: ['GET'])]
    public function prospects(Request $request, ProspectRepository $prospects): Response
    {
        $total = $prospects->count([]);
        $pages = max(1, (int) ceil($total / 20));
        $page = max(1, min($pages, $request->query->getInt('page', 1)));

        return $this->render('admin/prospects.html.twig', ['prospects' => $prospects->page($page), 'total' => $total, 'page' => $page, 'pages' => $pages]);
    }
}
