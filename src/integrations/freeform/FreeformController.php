<?php

namespace digitalpulsebe\craftmultitranslator\integrations\freeform;

use Craft;
use craft\models\Site;
use digitalpulsebe\craftmultitranslator\controllers\BaseController;
use digitalpulsebe\craftmultitranslator\MultiTranslator;
use Solspace\Freeform\Form\Form;
use Solspace\Freeform\Freeform;
use yii\web\BadRequestHttpException;
use yii\web\ForbiddenHttpException;
use yii\web\NotFoundHttpException;
use yii\web\Response;

/**
 * Registered as multi-translator/freeform/* by FreeformIntegration::register().
 */
class FreeformController extends BaseController
{
    public function beforeAction($action): bool
    {
        if (!parent::beforeAction($action)) {
            return false;
        }

        $this->requirePermission('multiTranslateContent');

        if (!FreeformIntegration::isAvailable()) {
            throw new NotFoundHttpException(Craft::t('multi-translator', 'Translating Freeform forms requires Freeform Pro with Site-Aware Forms enabled.'));
        }

        return true;
    }

    public function actionIndex(?int $formId = null): Response
    {
        $user = Craft::$app->getUser();
        $sitesService = Craft::$app->getSites();

        $sourceSites = array_values(array_filter(
            $sitesService->getAllSites(),
            fn(Site $site) => $user->checkPermission('editSite:' . $site->uid)
        ));

        $defaultSourceSite = in_array($sitesService->getPrimarySite(), $sourceSites, true)
            ? $sitesService->getPrimarySite()
            : ($sourceSites[0] ?? null);

        $forms = array_map(fn(Form $form) => [
            'id' => $form->getId(),
            'name' => $form->getName(),
            'handle' => $form->getHandle(),
            'translationsEnabled' => FreeformIntegration::isTranslationsEnabled($form),
            'sites' => array_filter(array_map(
                fn(int $siteId) => $sitesService->getSiteById($siteId)?->name,
                FreeformIntegration::getFormSiteIds($form)
            )),
        ], FreeformIntegration::getManageableForms());

        $targetOptions = $defaultSourceSite
            ? MultiTranslator::getInstance()->targetSites->getTargetSelectOptions(null, $defaultSourceSite->id, true)
            : [];

        return $this->renderTemplate('multi-translator/freeform/index', [
            'forms' => $forms,
            'selectedFormIds' => $formId ? [$formId] : [],
            'sourceSiteOptions' => array_map(fn(Site $site) => ['label' => "{$site->name} ({$site->language})", 'value' => $site->id], $sourceSites),
            'defaultSourceSiteId' => $defaultSourceSite?->id,
            'targetOptions' => $targetOptions,
        ]);
    }

    public function actionTranslate(): ?Response
    {
        $this->requirePostRequest();

        $request = Craft::$app->getRequest();
        $formIds = array_filter(array_map('intval', (array) $request->getBodyParam('formIds', [])));
        $sourceSite = $this->requireSite((int) $request->getRequiredBodyParam('sourceSiteId'));
        $target = (string) $request->getRequiredBodyParam('target');
        $enableTranslations = (bool) $request->getBodyParam('enableTranslations');

        if (empty($formIds)) {
            $this->setFailFlash(Craft::t('multi-translator', 'Select at least one form.'));
            return null;
        }

        if ($target === '') {
            $this->setFailFlash(Craft::t('multi-translator', 'Select a target.'));
            return null;
        }

        $this->requirePermission('editSite:' . $sourceSite->uid);

        // the queue job runs without a user: check the form permissions up front
        foreach ($formIds as $formId) {
            $form = Freeform::getInstance()->forms->getFormById($formId);

            if (!$form) {
                throw new BadRequestHttpException('Form not found.');
            }

            if (!FreeformIntegration::canManageForm($form)) {
                throw new ForbiddenHttpException('User is not authorized to perform this action.');
            }
        }

        $targetSitesService = MultiTranslator::getInstance()->targetSites;
        $targetSites = array_values(array_filter(
            $targetSitesService->resolveTargetSites($target, null, $sourceSite->id),
            fn(Site $site) => $site->id !== $sourceSite->id
        ));

        if (empty($targetSites)) {
            $this->setFailFlash(Craft::t('multi-translator', 'No target sites to translate to.'));
            return null;
        }

        foreach ($targetSites as $targetSite) {
            $this->requirePermission('editSite:' . $targetSite->uid);

            Craft::$app->getQueue()
                ->ttr(MultiTranslator::getInstance()->getSettings()->queueJobTtr)
                ->push(new TranslateFreeformFormsJob([
                    'formIds' => $formIds,
                    'sourceSiteHandle' => $sourceSite->handle,
                    'targetSiteHandle' => $targetSite->handle,
                    'enableTranslations' => $enableTranslations,
                    'description' => Craft::t('multi-translator', 'Translating {count} Freeform forms to {site}...', [
                        'count' => count($formIds),
                        'site' => $targetSite->name,
                    ]),
                ]));
        }

        $this->setSuccessFlash(Craft::t('multi-translator', 'Translation of {count} forms queued for {sites}', [
            'count' => count($formIds),
            'sites' => implode(', ', array_map(fn(Site $site) => $site->name, $targetSites)),
        ]));

        return $this->redirectToPostedUrl();
    }
}
