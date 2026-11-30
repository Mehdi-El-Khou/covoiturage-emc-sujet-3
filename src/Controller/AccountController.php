<?php

namespace App\Controller;

use App\Entity\User;
use App\Form\ProfileFormType;
use App\Repository\BookingRepository;
use App\Repository\ReviewRepository;
use App\Repository\TripRepository;
use App\Service\LicensePhotoUploader;
use App\Service\NationalIdPhotoUploader;
use App\Service\ProfilePhotoUploader;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class AccountController extends AbstractController
{
    #[Route('/account', name: 'app_account', methods: ['GET', 'POST'])]
    public function edit(
        Request $request,
        EntityManagerInterface $em,
        ProfilePhotoUploader $photos,
        LicensePhotoUploader $licenses,
        NationalIdPhotoUploader $nationalIds,
    ): Response {
        /** @var User $user */
        $user = $this->getUser();

        $form = $this->createForm(ProfileFormType::class, $user);
        $form->handleRequest($request);

        if ($form->isSubmitted()) {
            if ($form->isValid()) {
                /** @var UploadedFile|null $photo */
                $photo = $form->get('photoFile')->getData();
                if ($photo instanceof UploadedFile) {
                    $photos->upload($photo, $user);
                }

                /** @var UploadedFile|null $idRecto */
                $idRecto = $form->get('nationalIdRectoFile')->getData();
                if ($idRecto instanceof UploadedFile) {
                    $nationalIds->uploadRecto($idRecto, $user);
                }

                /** @var UploadedFile|null $idVerso */
                $idVerso = $form->get('nationalIdVersoFile')->getData();
                if ($idVerso instanceof UploadedFile) {
                    $nationalIds->uploadVerso($idVerso, $user);
                }

                /** @var UploadedFile|null $licenseRecto */
                $licenseRecto = $form->get('licensePhotoRectoFile')->getData();
                if ($licenseRecto instanceof UploadedFile) {
                    $licenses->uploadRecto($licenseRecto, $user);
                }

                /** @var UploadedFile|null $licenseVerso */
                $licenseVerso = $form->get('licensePhotoVersoFile')->getData();
                if ($licenseVerso instanceof UploadedFile) {
                    $licenses->uploadVerso($licenseVerso, $user);
                }

                $em->flush();
                $this->addFlash('success', 'flash.profile_saved');

                return $this->redirectToRoute('app_account');
            }

            $em->refresh($user);
        }

        return $this->render('account/edit.html.twig', [
            'form' => $form,
        ]);
    }

    #[Route('/users/{id}', name: 'app_profile_show', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function show(
        User $user,
        ReviewRepository $reviews,
        TripRepository $trips,
        BookingRepository $bookings,
        ClockInterface $clock,
    ): Response {
        $now = $clock->now();

        return $this->render('account/show.html.twig', [
            'profile' => $user,
            'rating' => $reviews->getRatingSummary($user),
            'reviews' => $reviews->findLatestForTarget($user),
            'trips_as_driver' => $trips->countFinishedByDriver($user, $now),
            'trips_as_passenger' => $bookings->countCompletedByPassenger($user, $now),
            'cancelled_trips' => $trips->countCancelledByDriver($user),
        ]);
    }
}
