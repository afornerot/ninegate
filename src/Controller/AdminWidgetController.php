<?php

namespace App\Controller;

use App\Entity\Widget;
use App\Form\AdminWidgetType;
use App\Repository\PageWidgetRepository;
use App\Repository\WidgetRepository;
use App\Service\WidgetConfigResolver;
use App\Service\WidgetConfigService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

class AdminWidgetController extends AbstractController
{
    public function __construct(
        private EntityManagerInterface $em,
        private WidgetRepository $widgetRepository,
        private PageWidgetRepository $pageWidgetRepository,
        private WidgetConfigService $widgetConfigService,
        private WidgetConfigResolver $widgetConfigResolver,
    ) {
    }

    #[Route('/admin/widget', name: 'app_admin_widget_list')]
    public function list(): Response
    {
        $widgets = $this->widgetRepository->findBy([], ['title' => 'ASC']);

        return $this->render('widget/admin_list.html.twig', [
            'usemenu' => true,
            'usesidebar' => true,
            'title' => 'Widgets',
            'widgets' => $widgets,
        ]);
    }

    #[Route('/admin/widget/toggle/{id}', name: 'app_admin_widget_toggle')]
    public function toggle(int $id): Response
    {
        $widget = $this->widgetRepository->find($id);
        if ($widget) {
            $widget->setEnabled(!$widget->isEnabled());
            $this->em->flush();
            $this->addFlash('success', $widget->isEnabled() ? 'Widget activé' : 'Widget désactivé');
        }

        return $this->redirectToRoute('app_admin_widget_list');
    }

    #[Route('/admin/widget/submit', name: 'app_admin_widget_submit')]
    public function submit(Request $request): Response
    {
        $templateId = $request->query->getInt('template');
        $template = $templateId ? $this->widgetRepository->find($templateId) : null;

        if (!$template || !$template->isTemplate()) {
            return $this->render('widget/admin_submit.html.twig', [
                'usemenu' => true,
                'usesidebar' => true,
                'title' => 'Nouveau widget',
                'templates' => $this->widgetRepository->findBy(['isTemplate' => true, 'enabled' => true], ['title' => 'ASC']),
            ]);
        }

        $widget = new Widget();
        $widget->setTemplate($template);
        $widget->setRoute($template->getRoute());
        $widget->setTitle($template->getTitle());
        $widget->setDescription($template->getDescription());
        $widget->setIcon($template->getIcon());
        $widget->setTitleBgColor($template->getTitleBgColor());
        $widget->setTitleFontColor($template->getTitleFontColor());
        $widget->setBodyBgColor($template->getBodyBgColor());
        $widget->setBodyFontColor($template->getBodyFontColor());
        $widget->setWithBorder($template->isWithBorder());
        $widget->setWithTitle($template->isWithTitle());
        $widget->setHeight($template->getHeight());
        $widget->setHideIfEmpty($template->isHideIfEmpty());
        $widget->setEnabled(true);
        $widget->setSelectable(true);
        $widget->setIsTemplate(false);

        return $this->handleForm($widget, $request, true);
    }

    #[Route('/admin/widget/update/{id}', name: 'app_admin_widget_update')]
    public function update(int $id, Request $request): Response
    {
        $widget = $this->widgetRepository->find($id);
        if (!$widget || null !== $widget->getCode()) {
            return $this->redirectToRoute('app_admin_widget_list');
        }

        if (!$widget->getTemplate() && $widget->isTemplate()) {
            return $this->redirectToRoute('app_admin_widget_list');
        }

        return $this->handleForm($widget, $request, false);
    }

    private function handleForm(Widget $widget, Request $request, bool $isNew): Response
    {
        $template = $widget->getTemplate() ?? $widget;
        $configFields = $this->widgetConfigResolver->getFieldDefinitions($template);

        $form = $this->createForm(AdminWidgetType::class, $widget);

        $configForm = null;
        if (!empty($configFields)) {
            $configData = $this->widgetConfigResolver->resolveSettings($widget);
            $configForm = $this->widgetConfigService->buildConfigForm($configFields, $configData);
            if ($configForm) {
                $configForm->handleRequest($request);
            }
        }

        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            if ($configForm && $configForm->isSubmitted() && $configForm->isValid()) {
                $configData = $configForm->getData();
                foreach ($configData as $key => $value) {
                    if (isset($configFields[$key]) && ($configFields[$key]['type'] ?? '') === 'entity') {
                        if (null === $value) {
                            $configData[$key] = null;
                        } elseif (is_object($value) && method_exists($value, 'getId')) {
                            $configData[$key] = $value->getId();
                        }
                    }
                }
                $widget->setSettings(array_intersect_key($configData, $configFields));
            }

            if ($isNew) {
                $this->em->persist($widget);
            }
            $this->em->flush();

            $this->addFlash('success', $isNew ? 'Widget créé' : 'Widget modifié');

            return $this->redirectToRoute('app_admin_widget_list');
        }

        return $this->render('widget/admin_edit.html.twig', [
            'usemenu' => true,
            'usesidebar' => true,
            'title' => $isNew ? 'Nouveau widget' : 'Modifier le widget',
            'form' => $form,
            'configForm' => $configForm,
            'widget' => $widget,
            'template' => $widget->getTemplate(),
        ]);
    }

    #[Route('/admin/widget/delete/{id}', name: 'app_admin_widget_delete')]
    public function delete(int $id): Response
    {
        $widget = $this->widgetRepository->find($id);
        if (!$widget || null !== $widget->getCode() || $widget->isTemplate()) {
            return $this->redirectToRoute('app_admin_widget_list');
        }

        $used = $this->pageWidgetRepository->count(['widget' => $widget]);
        $children = $this->widgetRepository->count(['template' => $widget]);
        if ($used > 0 || $children > 0) {
            $this->addFlash('error', 'Ce widget est utilisé et ne peut pas être supprimé.');

            return $this->redirectToRoute('app_admin_widget_list');
        }

        $this->em->remove($widget);
        $this->em->flush();
        $this->addFlash('success', 'Widget supprimé');

        return $this->redirectToRoute('app_admin_widget_list');
    }
}
