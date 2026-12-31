<?php

namespace App\Controller;

use App\Service\EditorialContent;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/** Pages d'offre : on y arrive depuis un e-mail ou une annonce, elles ne sont pas proposées aux moteurs. */
final class OfferController extends AbstractController
{
    #[Route(path: ['fr' => '/offre/remplacer-excel'], name: 'app_offer_excel', methods: ['GET'])]
    public function excel(EditorialContent $editorial): Response
    {
        return $this->render('offers/excel.html.twig', ['cases' => $editorial->cases()]);
    }
}
