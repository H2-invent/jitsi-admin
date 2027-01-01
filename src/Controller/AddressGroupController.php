<?php

namespace App\Controller;

use App\Entity\AddressGroup;
use App\Form\Type\AddressGroupType;
use App\Helper\JitsiAdminController;
use App\Service\IndexGroupsService;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Contracts\Translation\TranslatorInterface;

class AddressGroupController extends JitsiAdminController
{
    #[\Symfony\Component\Routing\Attribute\Route(path: 'room/address/group/new', name: 'address_group_new')]
    public function new(Request $request, TranslatorInterface $translator, IndexGroupsService $indexGroupsService): Response
    {
        $addressGroup = new AddressGroup();
        $addressGroup->setCreatedAt(new \DateTimeImmutable());
        $addressGroup->setLeader($this->getUser());
        $title  = $translator->trans('Neue Kontaktgruppe erstellen');
        $isEdit = false;

        if ($request->get('id')) {
            $addressGroup = $this->doctrine->getRepository(AddressGroup::class)->findOneBy(['id' => $request->get('id')]);
            if (!$addressGroup || $addressGroup->getLeader() !== $this->getUser()) {
                throw new NotFoundHttpException($translator->trans('Nicht gefunden'));
            }
            $title  = $translator->trans('Kontaktgruppe bearbeiten');
            $isEdit = true;
        }
        $form = $this->createForm(AddressGroupType::class, $addressGroup, ['user' => $this->getUser()]);

        try {
            $form->handleRequest($request);
            if ($form->isSubmitted() && $form->isValid()) {
                $existingName = $this->doctrine->getRepository(AddressGroup::class)->findOneBy([
                    'name'   => $addressGroup->getName(),
                    'leader' => $this->getUser(),
                ]);
                if ($existingName && (!$isEdit || $existingName->getId() !== $addressGroup->getId())) {
                    $this->addFlash('danger', $translator->trans('Es existiert bereits eine Gruppe mit diesem Namen.'));
                    return $this->redirectToRoute('dashboard');
                }
                $this->persistAddressGroup($addressGroup, $indexGroupsService);
                $this->addFlash('success', $translator->trans('Kontaktgruppe erfolgreich angelegt'));
                return $this->redirectToRoute('dashboard');
            }
        } catch (\Throwable $exception) {
            $this->logger->error('Could not save the address group', ['exception' => $exception]);
            $snack = $translator->trans('Fehler, Bitte kontrollieren Sie ihre Daten.');
            $this->addFlash('danger', $snack);
            return $this->redirectToRoute('dashboard');
        }

        return $this->render(
            'address_group/index.html.twig',
            [
                'form'  => $form->createView(),
                'title' => $title
            ]
        );
    }

    #[\Symfony\Component\Routing\Attribute\Route(path: 'room/address/group/new-ajax', name: 'address_group_new_ajax', methods: ['POST'])]
    public function newAjax(Request $request, TranslatorInterface $translator, IndexGroupsService $indexGroupsService): Response
    {
        $addressGroup = new AddressGroup();
        $addressGroup->setCreatedAt(new \DateTimeImmutable());
        $addressGroup->setLeader($this->getUser());
        $isEdit = false;

        if ($request->get('id')) {
            $addressGroup = $this->doctrine->getRepository(AddressGroup::class)->findOneBy(['id' => $request->get('id')]);
            if (!$addressGroup || $addressGroup->getLeader() !== $this->getUser()) {
                return new JsonResponse(['error' => $translator->trans('Nicht gefunden')], Response::HTTP_NOT_FOUND);
            }
            $isEdit = true;
        }
        $form = $this->createForm(AddressGroupType::class, $addressGroup, ['user' => $this->getUser()]);

        try {
            $form->handleRequest($request);
            if ($form->isSubmitted() && $form->isValid()) {
                $existingName = $this->doctrine->getRepository(AddressGroup::class)->findOneBy([
                    'name'   => $addressGroup->getName(),
                    'leader' => $this->getUser(),
                ]);
                if ($existingName && (!$isEdit || $existingName->getId() !== $addressGroup->getId())) {
                    return new JsonResponse(['error' => $translator->trans('Es existiert bereits eine Gruppe mit diesem Namen.')], Response::HTTP_BAD_REQUEST);
                }
                $this->persistAddressGroup($addressGroup, $indexGroupsService);
                $this->doctrine->getManager()->refresh($this->getUser());
                return $this->render('addressbook/__addressGroups.html.twig');
            }
        } catch (\Throwable $exception) {
            $this->logger->error('Could not save the address group', ['exception' => $exception]);
            return new JsonResponse(['error' => $translator->trans('Fehler, Bitte kontrollieren Sie ihre Daten.')], Response::HTTP_BAD_REQUEST);
        }

        $errors = [];
        foreach ($form->getErrors(true) as $error) {
            $errors[] = $error->getMessage();
        }

        return new JsonResponse(['errors' => $errors], Response::HTTP_BAD_REQUEST);
    }

    #[\Symfony\Component\Routing\Attribute\Route(path: 'room/address/group/remove', name: 'address_group_remove')]
    public function remove(Request $request, TranslatorInterface $translator): Response
    {
        $addressGroup = $this->doctrine->getRepository(AddressGroup::class)->findOneBy(['id' => $request->get('id')]);
        if (!$addressGroup || $addressGroup->getLeader() != $this->getUser()) {
            throw new NotFoundHttpException($translator->trans('Nicht gefunden'));
        }

        $em = $this->doctrine->getManager();
        $em->remove($addressGroup);
        $em->flush();
        $this->addFlash('success', $translator->trans('Kontaktgruppe gelöscht'));

        return $this->redirectToRoute('dashboard');
    }

    #[\Symfony\Component\Routing\Attribute\Route(path: 'room/address/group/remove-ajax', name: 'address_group_remove_ajax', methods: ['POST'])]
    public function removeAjax(Request $request, TranslatorInterface $translator): Response
    {
        $addressGroup = $this->doctrine->getRepository(AddressGroup::class)->findOneBy(['id' => $request->get('id')]);
        if (!$addressGroup || $addressGroup->getLeader() != $this->getUser()) {
            return new JsonResponse(['error' => $translator->trans('Nicht gefunden')], Response::HTTP_NOT_FOUND);
        }

        $em = $this->doctrine->getManager();
        $em->remove($addressGroup);
        $em->flush();
        $this->doctrine->getManager()->refresh($this->getUser());

        return $this->render('addressbook/__addressGroups.html.twig');
    }

    private function persistAddressGroup(AddressGroup $addressGroup, IndexGroupsService $indexGroupsService): void
    {
        $addressGroup->setUpdatedAt(new \DateTimeImmutable());
        $addressGroup->setIndexer($indexGroupsService->indexGroup($addressGroup));
        $em = $this->doctrine->getManager();
        $em->persist($addressGroup);
        $em->flush();
    }
}
