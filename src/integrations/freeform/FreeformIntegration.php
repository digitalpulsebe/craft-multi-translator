<?php

namespace digitalpulsebe\craftmultitranslator\integrations\freeform;

use Craft;
use craft\events\RegisterUrlRulesEvent;
use craft\web\UrlManager;
use digitalpulsebe\craftmultitranslator\MultiTranslator;
use Solspace\Freeform\Form\Form;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Library\Helpers\PermissionHelper;
use Solspace\Freeform\Library\Helpers\SitesHelper;
use Solspace\Freeform\Records\Form\FormSiteRecord;
use yii\base\Event;

/**
 * Optional integration with Solspace Freeform: translate the per-site texts of Freeform forms.
 *
 * Freeform stores per-site form translations since 5.7.0, only in the Pro edition with "Site-Aware Forms" enabled.
 * Nothing of this integration is loaded when Freeform is not installed.
 */
class FreeformIntegration
{
    public const PLUGIN_HANDLE = 'freeform';
    public const MIN_VERSION = '5.7.0';

    /**
     * Freeform is installed, enabled and recent enough to support form translations.
     */
    public static function isInstalled(): bool
    {
        $plugins = Craft::$app->getPlugins();

        if (!$plugins->isPluginEnabled(self::PLUGIN_HANDLE) || !class_exists(Freeform::class)) {
            return false;
        }

        $version = $plugins->getPlugin(self::PLUGIN_HANDLE)?->getVersion();

        return $version && version_compare($version, self::MIN_VERSION, '>=');
    }

    /**
     * Form translations can be used: Freeform Pro with Site-Aware Forms enabled.
     */
    public static function isAvailable(): bool
    {
        return self::isInstalled() && SitesHelper::isEnabled();
    }

    public static function register(MultiTranslator $plugin): void
    {
        if (!self::isInstalled()) {
            return;
        }

        $plugin->controllerMap['freeform'] = FreeformController::class;

        Event::on(
            UrlManager::class,
            UrlManager::EVENT_REGISTER_CP_URL_RULES,
            function (RegisterUrlRulesEvent $event) {
                $event->rules['multi-translator/freeform'] = 'multi-translator/freeform/index';
            }
        );
    }

    /**
     * Sub navigation item for the plugin's CP section, or null when not available for the current user.
     */
    public static function getCpNavItem(): ?array
    {
        if (!Craft::$app->getUser()->checkPermission('multiTranslateContent') || !self::isAvailable()) {
            return null;
        }

        return ['label' => Craft::t('multi-translator', 'Freeform Forms'), 'url' => 'multi-translator/freeform'];
    }

    /**
     * Whether the current user may edit this form in Freeform.
     */
    public static function canManageForm(Form $form): bool
    {
        $permission = Freeform::PERMISSION_FORMS_MANAGE;

        return PermissionHelper::checkPermission($permission)
            || PermissionHelper::checkPermission(PermissionHelper::prepareNestedPermission($permission, $form->getId()));
    }

    /**
     * Non-archived forms the current user may edit.
     *
     * @return Form[]
     */
    public static function getManageableForms(): array
    {
        $forms = Freeform::getInstance()->forms->getAllNonArchivedForms(true);

        return array_values(array_filter($forms, fn(Form $form) => self::canManageForm($form)));
    }

    /**
     * Ids of the sites a form is available in (a form without site selection is available in all sites).
     *
     * @return int[]
     */
    public static function getFormSiteIds(Form $form): array
    {
        $siteIds = FormSiteRecord::find()
            ->select('siteId')
            ->where(['formId' => $form->getId()])
            ->column();

        $siteIds = array_map('intval', $siteIds);

        return $siteIds ?: Craft::$app->getSites()->getAllSiteIds();
    }

    public static function isTranslationsEnabled(Form $form): bool
    {
        return Freeform::getInstance()->translations->isTranslationsEnabled($form);
    }
}
