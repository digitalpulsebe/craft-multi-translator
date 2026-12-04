<?php

namespace digitalpulsebe\craftmultitranslator\integrations\freeform;

use Craft;
use craft\queue\BaseJob;
use digitalpulsebe\craftmultitranslator\MultiTranslator;
use Exception;
use Solspace\Freeform\Freeform;

class TranslateFreeformFormsJob extends BaseJob
{
    /** @var int[] */
    public array $formIds = [];
    public string $sourceSiteHandle;
    public string $targetSiteHandle;
    public bool $enableTranslations = false;

    protected function defaultDescription(): ?string
    {
        return Craft::t('multi-translator', 'Translating Freeform forms...');
    }

    public function execute($queue): void
    {
        $sites = Craft::$app->getSites();
        $sourceSite = $sites->getSiteByHandle($this->sourceSiteHandle);
        $targetSite = $sites->getSiteByHandle($this->targetSiteHandle);

        if (!$sourceSite || !$targetSite) {
            throw new Exception(Craft::t('multi-translator', 'Site not found.'));
        }

        $translator = new FreeformFormTranslator();
        $formCount = count($this->formIds);
        $errors = [];

        foreach (array_values($this->formIds) as $i => $formId) {
            $this->setProgress($queue, $i / max($formCount, 1), Craft::t('multi-translator', 'Translating form {current}/{total} to {site}', [
                'current' => $i + 1,
                'total' => $formCount,
                'site' => $targetSite->name,
            ]));

            $form = Freeform::getInstance()->forms->getFormById((int) $formId);

            if (!$form) {
                continue;
            }

            if (!in_array($targetSite->id, FreeformIntegration::getFormSiteIds($form), true)) {
                MultiTranslator::log("Freeform form {$form->getHandle()} is not available in site {$targetSite->handle}, skipped.");
                continue;
            }

            try {
                $translator->translate($form, $sourceSite, $targetSite, $this->enableTranslations);
            } catch (\Throwable $throwable) {
                MultiTranslator::error([
                    'message' => 'Error while translating a Freeform form.',
                    'form' => $form->getHandle(),
                    'targetSite' => $targetSite->handle,
                    'error' => $throwable->getMessage(),
                ]);
                $errors[] = $form->getHandle() . ': ' . $throwable->getMessage();
            }
        }

        if (!empty($errors)) {
            throw new Exception(Craft::t('multi-translator', 'Errors while translating Freeform forms: {errors}', ['errors' => implode('; ', $errors)]));
        }

        $this->setProgress($queue, 1, Craft::t('multi-translator', 'done'));
    }
}
