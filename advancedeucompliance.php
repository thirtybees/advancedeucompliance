<?php
/**
 * 2007-2016 PrestaShop
 *
 * Thirty Bees is an extension to the PrestaShop e-commerce software developed by PrestaShop SA
 * Copyright (C) 2017-2024 thirty bees
 *
 * NOTICE OF LICENSE
 *
 * This source file is subject to the Academic Free License (AFL 3.0)
 * that is bundled with this package in the file LICENSE.txt.
 * It is also available through the world-wide-web at this URL:
 * https://opensource.org/licenses/afl-3.0.php
 * If you did not receive a copy of the license and are unable to
 * obtain it through the world-wide-web, please send an email
 * to license@thirtybees.com so we can send you a copy immediately.
 *
 * @author    Thirty Bees <modules@thirtybees.com>
 * @author    PrestaShop SA <contact@prestashop.com>
 * @copyright 2017-2024 thirty bees
 * @copyright 2007-2016 PrestaShop SA
 * @license   https://opensource.org/licenses/afl-3.0.php  Academic Free License (AFL 3.0)
 * PrestaShop is an internationally registered trademark & property of PrestaShop SA
 */

use AdvancedEUComplianceModule\AeucCMSRoleEmailEntity;
use AdvancedEUComplianceModule\AeucEmailEntity;
use AdvancedEUComplianceModule\LegalPdf;

if (!defined('_TB_VERSION_')) {
    exit;
}

require_once __DIR__.'/classes/AeucCMSRoleEmailEntity.php';
require_once __DIR__.'/classes/AeucEmailEntity.php';
require_once __DIR__.'/classes/LegalPdf.php';

/**
 * Class Advancedeucompliance
 */
class Advancedeucompliance extends Module
{
    const LEGAL_NO_ASSOC = 'NO_ASSOC';
    const LEGAL_NOTICE = 'LEGAL_NOTICE';
    const LEGAL_CONDITIONS = 'LEGAL_CONDITIONS';
    const LEGAL_REVOCATION = 'LEGAL_REVOCATION';
    const LEGAL_REVOCATION_FORM = 'LEGAL_REVOCATION_FORM';
    const LEGAL_PRIVACY = 'LEGAL_PRIVACY';
    const LEGAL_ENVIRONMENTAL = 'LEGAL_ENVIRONMENTAL';

    const LEGAL_SHIP_PAY = 'LEGAL_SHIP_PAY';
    const DEFAULT_PS_PRODUCT_WEIGHT_PRECISION = 2;

    /**
     * Prefix of the settings that hold the CMS page of a role for one shop or shop group
     */
    const SHOP_PAGE_PREFIX = 'AEUC_CMS_';

    /**
     * @var bool
     */
    protected $configForm = false;

    /**
     * @var Core_Foundation_Database_EntityManager
     */
    protected $entityManager;

    /**
     * @var Core_Foundation_FileSystem_FileSystem
     */
    protected $filesystem;

    /**
     * @var Core_Business_Email_EmailLister
     */
    protected $emails;

    /**
     * @var array
     */
    protected $errors = [];

    /**
     * @var array
     */
    protected $missingTemplates = [];

    /**
     * @var int|null Shop of the mail that is being sent, null when the core does not tell
     */
    protected $mailShopId = null;

    /**
     * @var bool The legal texts of the mail that is being sent need no further work
     */
    protected $legalTextsHandled = false;

    /**
     * @var array Values that do not change during one request, see remember()
     */
    protected $requestCache = [];

    /**
     * Advancedeucompliance constructor.
     *
     * @param Core_Foundation_Database_EntityManager $entityManager
     * @param Core_Foundation_FileSystem_FileSystem $fs
     * @param Core_Business_Email_EmailLister $email
     *
     * @throws PrestaShopException
     */
    public function __construct(
        Core_Foundation_Database_EntityManager $entityManager,
        Core_Foundation_FileSystem_FileSystem $fs,
        Core_Business_Email_EmailLister $email
    ) {
        $this->name = 'advancedeucompliance';
        $this->tab = 'administration';
        $this->version = '3.3.4';
        $this->author = 'thirty bees';
        $this->need_instance = 0;
        $this->bootstrap = true;

        parent::__construct();

        /* Register dependencies to module */
        $this->entityManager = $entityManager;
        $this->filesystem = $fs;
        $this->emails = $email;

        $this->displayName = $this->l('Advanced EU Compliance');
        $this->description = $this->l('This module helps European merchants comply with applicable e-commerce laws.');
        $this->confirmUninstall = $this->l('Are you sure you want to uninstall this module?');
    }

    /**
     * Install this module
     *
     * @return bool Indicates whether this module has been successfully installed
     *
     * @throws Core_Foundation_FileSystem_Exception
     * @throws PrestaShopDatabaseException
     * @throws PrestaShopException
     */
    public function install()
    {
        // The core replaces the translations by its language pack, which can be older than this module
        $translations = [];
        foreach ([__DIR__.'/translations/en.php', __DIR__.'/translations/nl.php'] as $file) {
            $translations[$file] = file_get_contents($file);
        }

        $return = parent::install() &&
            $this->restoreTranslations($translations) &&
            $this->loadTables() &&
            $this->installHooks() &&
            $this->registerModulesBackwardCompatHook() &&
            $this->registerHook('header') &&
            $this->registerHook('displayProductPriceBlock') &&
            $this->registerHook('overrideTOSDisplay') &&
            $this->registerHook('actionEmailSendBefore') &&
            $this->registerHook('actionEmailAddAfterContent') &&
            $this->registerHook('advancedPaymentOptions') &&
            $this->registerHook('displayAfterShoppingCartBlock') &&
            $this->registerHook('displayBeforeShoppingCartBlock') &&
            $this->registerHook('displayCartTotalPriceLabel') &&
            $this->createConfig();

        $this->emptyTemplatesCache();

        return (bool) $return;
    }

    /**
     * Put back the translation files that came with this module. Other languages keep those of the language pack.
     *
     * @param string[] $translations File content by path
     *
     * @return bool
     */
    protected function restoreTranslations(array $translations)
    {
        foreach ($translations as $file => $content) {
            if (file_put_contents($file, $content) === false) {
                $this->_errors[] = sprintf($this->l('Could not write file %s'), $file);

                return false;
            }
        }

        return true;
    }

    /**
     * Load database tables
     *
     * @return bool
     *
     * @throws Core_Foundation_FileSystem_Exception
     * @throws PrestaShopException
     */
    public function loadTables()
    {
        $state = true;

        // Create module's table
        AeucCMSRoleEmailEntity::createDatabase();
        AeucEmailEntity::createDatabase();

        // Fill in CMS ROLE
        $rolesArray = $this->getCMSRoles();
        $roles = array_keys($rolesArray);

        $cmsRoleRepository = $this->getCMSRoleRepository();

        foreach ($roles as $role) {
            if (!$cmsRoleRepository->findOneByName($role)) {
                /** @var CMSRole $cmsRole */
                $cmsRole = $cmsRoleRepository->getNewEntity();
                $cmsRole->id_cms = 0; // No assoc at this time
                $cmsRole->name = $role;
                $state &= (bool) $cmsRole->save();
            }
        }

        return $this->addMissingMails() && $state;
    }

    /**
     * Fill the mail list with every mail template of the core and the themes that is not in it yet
     *
     * @return bool
     *
     * @throws PrestaShopException
     */
    protected function addMissingMails()
    {
        $known = array_column(AeucEmailEntity::getAll(), 'filename');
        $folders = array_merge(glob(_PS_MAIL_DIR_.'*', GLOB_ONLYDIR), glob(_PS_ALL_THEMES_DIR_.'*/mails/*', GLOB_ONLYDIR));
        $result = true;
        foreach ($folders as $folder) {
            foreach (array_diff((array) $this->emails->getAvailableMails($folder), $known) as $mail) {
                $email = new AeucEmailEntity();
                $email->filename = (string) $mail;
                $email->display_name = $this->emails->getCleanedMailName($mail);
                $result = $email->save() && $result;
                $known[] = $mail;
            }
        }

        return $result;
    }

    /**
     * Install general hooks
     *
     * @return bool
     *
     * @throws PrestaShopDatabaseException
     * @throws PrestaShopException
     */
    public function installHooks()
    {
        $hooks = [
            'displayBeforeShoppingCartBlock' => [
                'name'        => 'display before Shopping cart block',
                'description' => 'Display content after Shopping Cart',
            ],
            'displayAfterShoppingCartBlock'  => [
                'name'        => 'display after Shopping cart block',
                'description' => 'Display content after Shopping Cart',
            ],
            'displayPaymentEu'               => [
                'name'        => 'Display EU payment options (helper)',
                'description' => 'Hook to display payment options',
            ],
        ];

        $return = true;

        foreach ($hooks as $hookName => $hook) {
            if (Hook::getIdByName($hookName)) {
                continue;
            }

            $newHook = new Hook();
            $newHook->name = $hookName;
            $newHook->title = $hookName;
            $newHook->description = $hook['description'];
            $newHook->position = true;
            $newHook->live_edit = false;

            if (!$newHook->add()) {
                $return &= false;
                $this->errors[] = $this->l('Could not install new hook').': '.$hookName;
            }

        }

        return $return;
    }

    /**
     * @return bool
     *
     * @throws PrestaShopDatabaseException
     * @throws PrestaShopException
     */
    public function registerModulesBackwardCompatHook()
    {
        $return = true;
        $modulesToCheck = [
            'bankwire',
            'cheque',
            'paypal',
            'adyen',
            'hipay',
            'cashondelivery',
            'sofortbanking',
            'pigmbhpaymill',
            'ogone',
            'moneybookers',
            'syspay',
            'paylikepayment',
            'lunarpayment',
        ];
        $displayPaymentEuHookId = (int) Hook::getIdByName('displayPaymentEu');
        $alreadyHookedModulesIds = array_keys(Hook::getModulesFromHook($displayPaymentEuHookId));

        foreach ($modulesToCheck as $moduleName) {
            if (($module = Module::getInstanceByName($moduleName)) !== false &&
                Module::isInstalled($moduleName) &&
                $module->active &&
                !in_array($module->id, $alreadyHookedModulesIds) &&
                !$module->isRegisteredInHook('displayPaymentEu')
            ) {
                $return &= $module->registerHook('displayPaymentEu');
            }
        }

        return $return;
    }

    /**
     * Create config
     *
     * @return bool
     *
     * @throws PrestaShopException
     */
    public function createConfig()
    {
        $deliveryTimeAvailableValues = [];
        $deliveryTimeOosValues = [];
        $shoppingCartTextBefore = [];
        $shoppingCartTextAfter = [];

        $langsRepository = $this->entityManager->getRepository('Language');
        $langs = $langsRepository->findAll();

        foreach ($langs as $lang) {
            $deliveryTimeAvailableValues[(int) $lang->id] = '';
            $deliveryTimeOosValues[(int) $lang->id] = '';
            $shoppingCartTextBefore[(int) $lang->id] = '';
            $shoppingCartTextAfter[(int) $lang->id] = '';
        }

        /* Base settings */
        $this->processAeucFeatAdvPaymentApi(false);
        $this->processAeucLabelRevocationTOS(false);
        $this->processAeucLabelRevocationVP(false);
        $this->processAeucLabelSpecificPrice(true);
        $this->processAeucLabelTaxIncExc(true);
        $this->processAeucLabelShippingIncExc(false);
        $this->processAeucLabelWeight(true);
        $this->processAeucLabelCombinationFrom(true);

        $isThemeCompliant = $this->isThemeCompliant();

        $psWeightPrecisionInstalled = Configuration::get('PS_PRODUCT_WEIGHT_PRECISION') ?
            (int) Configuration::get('PS_PRODUCT_WEIGHT_PRECISION') :
            Advancedeucompliance::DEFAULT_PS_PRODUCT_WEIGHT_PRECISION;

        return Configuration::updateValue('AEUC_FEAT_TELL_A_FRIEND', (bool) Module::isEnabled('sendtoafriend')) &&
            Configuration::updateGlobalValue('AEUC_MAIL_PDF', true) &&
            Configuration::updateValue('AEUC_FEAT_ADV_PAYMENT_API', false) &&
            Configuration::updateValue('AEUC_LABEL_DELIVERY_TIME_AVAILABLE', $deliveryTimeAvailableValues) &&
            Configuration::updateValue('AEUC_LABEL_DELIVERY_TIME_OOS', $deliveryTimeOosValues) &&
            Configuration::updateValue('AEUC_LABEL_SPECIFIC_PRICE', true) &&
            Configuration::updateValue('AEUC_LABEL_TAX_INC_EXC', true) &&
            Configuration::updateValue('AEUC_LABEL_WEIGHT', true) &&
            Configuration::updateValue('AEUC_LABEL_REVOCATION_TOS', false) &&
            Configuration::updateValue('AEUC_LABEL_REVOCATION_VP', true) &&
            Configuration::updateValue('AEUC_LABEL_SHIPPING_INC_EXC', false) &&
            Configuration::updateValue('AEUC_LABEL_COMBINATION_FROM', true) &&
            Configuration::updateValue('AEUC_SHOPPING_CART_TEXT_BEFORE', $shoppingCartTextBefore) &&
            Configuration::updateValue('AEUC_SHOPPING_CART_TEXT_AFTER', $shoppingCartTextAfter) &&
            Configuration::updateValue('AEUC_IS_THEME_COMPLIANT', (bool) $isThemeCompliant) &&
            Configuration::updateValue('PS_PRODUCT_WEIGHT_PRECISION', (int) $psWeightPrecisionInstalled);
    }

    /**
     * @return bool
     */
    public function isThemeCompliant()
    {
        $return = true;

        foreach ($this->getRequiredThemeTemplate() as $requiredTpl) {
            if (!is_file(_PS_THEME_DIR_.$requiredTpl)) {
                $this->missingTemplates[] = $requiredTpl;
                $return = false;
            }
        }

        return $return;
    }

    /**
     * @return array
     */
    public function getRequiredThemeTemplate()
    {
        return [
            'order-address-advanced.tpl',
            'order-carrier-advanced.tpl',
            'order-carrier-opc-advanced.tpl',
            'order-opc-advanced.tpl',
            'order-opc-new-account-advanced.tpl',
            'order-payment-advanced.tpl',
            'shopping-cart-advanced.tpl',
        ];
    }

    /**
     * Uninstall this module
     *
     * @return bool
     *
     * @throws PrestaShopDatabaseException
     * @throws PrestaShopException
     */
    public function uninstall()
    {
        LegalPdf::clearCache();

        return parent::uninstall() &&
            $this->dropConfig() &&
            $this->uninstallTables();
    }

    /**
     * Drop config
     *
     * @return bool
     *
     * @throws PrestaShopDatabaseException
     * @throws PrestaShopException
     */
    public function dropConfig()
    {
        // Remove roles
        $rolesArray = $this->getCMSRoles();
        $roles = array_keys($rolesArray);

        $cmsRoleRepository = $this->getCMSRoleRepository();

        foreach ($roles as $role) {
            $cmsRoleTmp = $cmsRoleRepository->findOneByName($role);
            if ($cmsRoleTmp) {
                $cmsRoleTmp->delete();
            }
            Configuration::deleteByName(static::SHOP_PAGE_PREFIX.$role);
        }

        return Configuration::deleteByName('AEUC_FEAT_TELL_A_FRIEND') &&
            Configuration::deleteByName('AEUC_MAIL_PDF') &&
            Configuration::deleteByName('AEUC_MAIL_PDF_COMBINED') &&
            Configuration::deleteByName('AEUC_FEAT_ADV_PAYMENT_API') &&
            Configuration::deleteByName('AEUC_LABEL_DELIVERY_TIME_AVAILABLE') &&
            Configuration::deleteByName('AEUC_LABEL_DELIVERY_TIME_OOS') &&
            Configuration::deleteByName('AEUC_LABEL_SPECIFIC_PRICE') &&
            Configuration::deleteByName('AEUC_LABEL_TAX_INC_EXC') &&
            Configuration::deleteByName('AEUC_LABEL_WEIGHT') &&
            Configuration::deleteByName('AEUC_LABEL_REVOCATION_TOS') &&
            Configuration::deleteByName('AEUC_LABEL_REVOCATION_VP') &&
            Configuration::deleteByName('AEUC_LABEL_SHIPPING_INC_EXC') &&
            Configuration::deleteByName('AEUC_LABEL_COMBINATION_FROM') &&
            Configuration::deleteByName('AEUC_SHOPPING_CART_TEXT_BEFORE') &&
            Configuration::deleteByName('AEUC_SHOPPING_CART_TEXT_AFTER') &&
            Configuration::deleteByName('AEUC_IS_THEME_COMPLIANT') &&
            Configuration::updateValue('PS_ADVANCED_PAYMENT_API', false) &&
            Configuration::updateValue('PS_ATCP_SHIPWRAP', false);
    }

    /**
     * @return bool
     *
     * @throws PrestaShopException
     */
    public function uninstallTables()
    {
        $state = true;
        foreach ([AeucCMSRoleEmailEntity::$definition['table'], AeucEmailEntity::$definition['table']] as $name) {
            $state = Db::getInstance()->execute('DROP TABLE IF EXISTS `'._DB_PREFIX_.bqSQL($name).'`') && $state;
        }

        return $state;
    }

    /**
     * @param bool $forceAll
     *
     * @return bool
     *
     * @throws PrestaShopDatabaseException
     * @throws PrestaShopException
     */
    public function disable($forceAll = false)
    {
        $isAdvancedApiDisabled = (bool) Configuration::updateValue('PS_ADVANCED_PAYMENT_API', false);
        $isAdvancedApiDisabled &= (bool) Configuration::updateValue('PS_ATCP_SHIPWRAP', false);

        return parent::disable() && $isAdvancedApiDisabled;
    }

    /**
     * @param array $param
     *
     * @return string
     *
     * @throws PrestaShopException
     * @throws SmartyException
     */
    public function hookDisplayCartTotalPriceLabel($param)
    {
        $smartyVars = [];
        if (Configuration::get('AEUC_LABEL_TAX_INC_EXC')) {
            $smartyVars['price']['tax_str_i18n'] = $this->getTaxLabel();
        }

        if (isset($param['from'])) {
            if ($param['from'] == 'shopping_cart') {
                $smartyVars['css_class'] = 'aeuc_tax_label_shopping_cart';
            }
            if ($param['from'] == 'blockcart') {
                $smartyVars['css_class'] = 'aeuc_tax_label_blockcart';
            }
        }

        $this->context->smarty->assign(['smartyVars' => $smartyVars]);

        return $this->display(__FILE__, 'displayCartTotalPriceLabel.tpl');
    }

    /**
     * Attach the legal texts linked to this mail as PDF files
     *
     * Runs before the mail content is built: when a PDF fails, hookActionEmailAddAfterContent adds the text to the mail.
     *
     * @param array $param Parameters of Mail::Send(), by reference
     *
     * @return void
     *
     * @throws PrestaShopException
     */
    public function hookActionEmailSendBefore($param)
    {
        $this->legalTextsHandled = false;
        $this->mailShopId = (int) $param['idShop'] ?: (int) $this->context->shop->id;
        $idShopGroup = (int) Shop::getGroupFromShop($this->mailShopId);
        if (!Configuration::get('AEUC_MAIL_PDF', null, $idShopGroup, $this->mailShopId)) {
            return;
        }

        $idLang = (int) $param['idLang'];
        $files = [];
        try {
            $pages = $this->getLegalPagesForMail((string) $param['template'], $idLang, $this->mailShopId);
            $oneFile = Configuration::get('AEUC_MAIL_PDF_COMBINED', null, $idShopGroup, $this->mailShopId);
            foreach ($pages ? array_chunk($pages, $oneFile ? count($pages) : 1) : [] as $filePages) {
                $files[] = [
                    'content' => LegalPdf::fromPages($filePages, $this->mailShopId, $this->context->smarty),
                    'name'    => ($filePages[0]->link_rewrite ?: 'legal-'.(int) $filePages[0]->id).'.pdf',
                    'mime'    => 'application/pdf',
                ];
            }
        } catch (Throwable $e) {
            trigger_error('Legal text could not be attached as PDF, it is added to the mail text instead: '.$e->getMessage(), E_USER_WARNING);

            return;
        }
        $this->legalTextsHandled = true;
        if (!$files) {
            return;
        }

        // The core passes nothing, one file or a list of files
        $current = $param['fileAttachment'] ?: [];
        if (!is_array($current) || isset($current['content'])) {
            $current = [$current];
        }
        $param['fileAttachment'] = array_merge(array_values($current), $files);
    }

    /**
     * CMS pages that have to go with a mail, the terms first and the withdrawal form last
     *
     * @param string $template Mail template name
     * @param int $idLang
     * @param int|null $idShop
     *
     * @return CMS[] With id_lang set to the language that was found
     *
     * @throws PrestaShopException
     */
    protected function getLegalPagesForMail($template, $idLang, $idShop)
    {
        $idMail = AeucEmailEntity::getMailIdFromTplFilename($template);
        $idRoles = $idMail ? array_column(AeucCMSRoleEmailEntity::getCMSRoleIdsFromIdMail($idMail), 'id_cms_role') : [];
        if (!$idRoles) {
            return [];
        }

        $idShop = (int) $idShop ?: (int) $this->context->shop->id;
        $idLangDefault = (int) Configuration::get('PS_LANG_DEFAULT', null, (int) Shop::getGroupFromShop($idShop), $idShop);
        $cmsRoles = $this->getCMSRoleRepository()->findByIdCmsRole($idRoles);
        $position = [static::LEGAL_CONDITIONS => -2, static::LEGAL_REVOCATION => -1, static::LEGAL_REVOCATION_FORM => 1];
        usort($cmsRoles, function ($a, $b) use ($position) {
            return [$position[$a->name] ?? 0, $a->id] <=> [$position[$b->name] ?? 0, $b->id];
        });
        $pages = [];
        foreach ($cmsRoles as $cmsRole) {
            $idCms = $this->getLegalPageId($cmsRole->name, $idShop);
            if (!$idCms) {
                continue;
            }
            foreach (array_unique([$idLang, $idLangDefault]) as $idLangPage) {
                $page = $this->getCMSRepository()->i10nFindOneById($idCms, $idLangPage, $idShop);
                if ($page && trim((string) $page->content) !== '') {
                    $page->id_lang = $idLangPage;
                    $page->content = $this->replaceShortcodes((string) $page->content, $idLangPage, $idShop);
                    $pages[$idCms] = $page;
                    continue 2;
                }
            }
            trigger_error(sprintf('CMS page %d (%s) has no text in shop %d, mail "%s" is sent without it', $idCms, $cmsRole->name, $idShop, $template), E_USER_WARNING);
        }

        return array_values($pages);
    }

    /**
     * Turn the shortcodes that the shop replaces on the CMS page into plain HTML for the mail and the PDF
     *
     * [page controller="contact"]text[/page] becomes a link to that page. Any other shortcode with an
     * opening and closing tag keeps only its text, so the customer never sees the code itself.
     *
     * @param string $content
     * @param int $idLang
     * @param int $idShop
     *
     * @return string
     *
     * @throws PrestaShopException
     */
    protected function replaceShortcodes($content, $idLang, $idShop)
    {
        return preg_replace_callback(
            '/\[([a-z][a-z0-9_-]*)((?:\s[^\]]*)?)\](.*?)\[\/\1\]/is',
            function ($match) use ($idLang, $idShop) {
                $text = $match[3];
                if (strtolower($match[1]) !== 'page'
                    || !preg_match('/\bcontroller\s*=\s*(?:&quot;|["\'])?([a-z0-9_-]+)/i', $match[2], $controller)
                ) {
                    return $text;
                }
                $link = $this->context->link->getPageLink($controller[1], null, (int) $idLang, null, false, (int) $idShop);

                return '<a href="'.htmlspecialchars($link, ENT_QUOTES, 'UTF-8').'">'.$text.'</a>';
            },
            $content
        );
    }

    /**
     * CMS page of a role: the page chosen for this shop or its group, or else the page for all shops
     *
     * @param string $roleName One of the LEGAL_* constants
     * @param int|null $idShop Current shop when empty
     *
     * @return int 0 when no page is linked
     *
     * @throws PrestaShopException
     */
    protected function getLegalPageId($roleName, $idShop = null)
    {
        $idShop = (int) $idShop ?: (int) $this->context->shop->id;
        $idCms = (int) Configuration::get(static::SHOP_PAGE_PREFIX.$roleName, null, (int) Shop::getGroupFromShop($idShop), $idShop);
        if ($idCms) {
            return $idCms;
        }
        $cmsRole = $this->getCMSRoleRepository()->findOneByName($roleName);

        return $cmsRole ? (int) $cmsRole->id_cms : 0;
    }

    /**
     * @return bool True when the settings page is opened for one shop or shop group
     *
     * @throws PrestaShopException
     */
    protected function isShopSpecificContext()
    {
        return Shop::isFeatureActive() && Shop::getContext() !== Shop::CONTEXT_ALL;
    }

    /**
     * @param array $param
     *
     * @throws PrestaShopException
     * @throws SmartyException
     * @throws Core_Foundation_Database_Exception
     */
    public function hookActionEmailAddAfterContent($param)
    {
        if ($this->legalTextsHandled) {
            return;
        }
        if (!isset($param['template']) || !isset($param['template_html']) || !isset($param['template_txt'])) {
            return;
        }

        $tplName = (string) $param['template'];
        $tplNameExploded = explode('.', $tplName);
        if (is_array($tplNameExploded)) {
            $tplName = (string) $tplNameExploded[0];
        }

        $cmsContents = [];
        foreach ($this->getLegalPagesForMail($tplName, (int) $param['id_lang'], $this->mailShopId) as $cmsPage) {
            $cmsContents[] = $cmsPage->content;
            $param['template_txt'] .= strip_tags($cmsPage->content);
        }
        if (!$cmsContents) {
            return;
        }

        $this->context->smarty->assign(['cms_contents' => $cmsContents]);
        $param['template_html'] .= $this->display(__FILE__, 'hook-email-wrapper.tpl');

    }

    /**
     * @throws PrestaShopException
     */
    public function hookHeader()
    {
        $cssRequired = [
            'index',
            'product',
            'order',
            'order-opc',
            'category',
            'products-comparison',
            'manufacturer',
            'supplier',
            'prices-drop',
            'best-sales',
            'new-products'
        ];
        
        $jsRequired = [
            'index',
            'product',
            'category',
            'products-comparison'
        ];

        if (isset($this->context->controller->php_self) && in_array($this->context->controller->php_self, $cssRequired)) {
            $this->context->controller->addCSS($this->_path.'views/css/aeuc_front.css', 'all');
        }
        
        
        if (isset($this->context->controller->php_self) && in_array($this->context->controller->php_self, $jsRequired)) {
            $this->context->controller->addJS($this->_path.'views/js/fo_aeuc_tnc.js', true);
        }
        
        if (Configuration::get('AEUC_FEAT_ADV_PAYMENT_API') && isset($this->context->controller->php_self) && $this->context->controller->php_self == 'order') {
            $this->context->controller->addJS(_THEME_JS_DIR_.'order-address.js');
        }
    }

    /**
     * @return string
     *
     * @throws Core_Foundation_Database_Exception
     * @throws PrestaShopException
     * @throws SmartyException
     */
    public function hookOverrideTOSDisplay()
    {
        $hasTosOverrideOpt = (bool) Configuration::get('AEUC_LABEL_REVOCATION_TOS');
        $cmsRepository = $this->getCMSRepository();

        if (!$cmsRepository instanceof Core_Business_CMS_CMSRepository) {
            return '';
        }
        // Check if cart has virtual product
        $hasVirtualProduct = Configuration::get('AEUC_LABEL_REVOCATION_VP') && $this->hasCartVirtualProduct($this->context->cart);
        Media::addJsDef(
            [
                'aeuc_has_virtual_products' => (bool) $hasVirtualProduct,
                'aeuc_virt_prod_err_str'    => Tools::htmlentitiesUTF8(
                    $this->l('Please check "Revocation of virtual products" box first !')
                ),
            ]
        );
        if ($hasTosOverrideOpt || Configuration::get('AEUC_LABEL_REVOCATION_VP')) {
            $this->context->controller->addJS($this->_path.'views/js/fo_aeuc_tnc.js', true);
        }

        $linkRevocations = '';

        // Get IDs of CMS pages required
        $cmsConditionsId = (int) Configuration::get('PS_CONDITIONS_CMS_ID');
        $cmsRevocationId = $this->getLegalPageId(static::LEGAL_REVOCATION);

        // Get misc vars
        $idLang = (int) $this->context->language->id;
        $idShop = (int) $this->context->shop->id;
        $isSslEnabled = (bool) Configuration::get('PS_SSL_ENABLED');
        $checkedTos = (bool)$this->context->cart->checkedTos;

        // Get CMS OBJs
        $cmsConditions = $cmsRepository->i10nFindOneById($cmsConditionsId, $idLang, $idShop);
        if (!Validate::isLoadedObject($cmsConditions)) {
            return '';
        }
        $linkConditions = $this->context->link->getCMSLink($cmsConditions, $cmsConditions->link_rewrite, $isSslEnabled);

        if (!strpos($linkConditions, '?')) {
            $linkConditions .= '?content_only=1';
        } else {
            $linkConditions .= '&content_only=1';
        }

        if ($hasTosOverrideOpt === true) {
            $cmsRevocations = $cmsRepository->i10nFindOneById($cmsRevocationId, $idLang, $idShop);
            // Get links to revocation page
            $linkRevocations = $this->context->link->getCMSLink($cmsRevocations, $cmsRevocations->link_rewrite, $isSslEnabled);

            if (!strpos($linkRevocations, '?')) {
                $linkRevocations .= '?content_only=1';
            } else {
                $linkRevocations .= '&content_only=1';
            }
        }

        $this->context->smarty->assign(
            [
                'has_tos_override_opt' => $hasTosOverrideOpt,
                'checkedTOS'           => $checkedTos,
                'link_conditions'      => $linkConditions,
                'link_revocations'     => $linkRevocations,
                'has_virtual_product'  => $hasVirtualProduct,
            ]
        );

        return $this->display(__FILE__, 'hookOverrideTOSDisplay.tpl');
    }

    /**
     * @return string
     *
     * @throws PrestaShopException
     * @throws SmartyException
     */
    public function hookDisplayBeforeShoppingCartBlock()
    {
        if ($this->context->controller instanceof OrderOpcController || property_exists($this->context->controller, 'step') && $this->context->controller->step == 3) {
            $cartText = Configuration::get('AEUC_SHOPPING_CART_TEXT_BEFORE', $this->context->language->id);

            if ($cartText) {
                $this->context->smarty->assign('cart_text', $cartText);

                return $this->display(__FILE__, 'displayShoppingCartBeforeBlock.tpl');
            }
        }

        return '';
    }

    /**
     * @param array $params
     *
     * @return string
     * @throws PrestaShopException
     * @throws SmartyException
     */
    public function hookDisplayAfterShoppingCartBlock($params)
    {
        $cartText = Configuration::get('AEUC_SHOPPING_CART_TEXT_AFTER', Context::getContext()->language->id);
        if ($cartText && isset($params['colspan_total'])) {
            $this->context->smarty->assign(
                [
                    'cart_text'     => $cartText,
                    'colspan_total' => (int) $params['colspan_total'],
                ]
            );

            return $this->display(__FILE__, 'displayShoppingCartAfterBlock.tpl');
        }

        return '';
    }

    /**
     * @param array $param
     *
     * @return string
     *
     * @throws Core_Foundation_Database_Exception
     * @throws PrestaShopDatabaseException
     * @throws PrestaShopException
     * @throws SmartyException
     */
    public function hookDisplayProductPriceBlock($param)
    {
        if (!isset($param['product']) || !isset($param['type'])) {
            return '';
        }

        // Themes call this hook several times for every product in a list: decide on the settings before
        // anything is loaded, and load each product, stock and label only once per request
        $type = (string) $param['type'];
        $idLang = (int) $this->context->language->id;
        switch ($type) {
            case 'before_price':
                if (!Configuration::get('AEUC_LABEL_COMBINATION_FROM')) {
                    return '';
                }
                break;
            case 'old_price':
                if (!Configuration::get('AEUC_LABEL_SPECIFIC_PRICE')) {
                    return '';
                }
                break;
            case 'price':
                if (!Configuration::get('AEUC_LABEL_TAX_INC_EXC') && !Configuration::get('AEUC_LABEL_SHIPPING_INC_EXC')) {
                    return '';
                }
                break;
            case 'weight':
                if (!Configuration::get('PS_DISPLAY_PRODUCT_WEIGHT') || !isset($param['hook_origin']) || $param['hook_origin'] !== 'product_sheet') {
                    return '';
                }
                break;
            case 'after_price':
                if (!Configuration::get('AEUC_LABEL_DELIVERY_TIME_AVAILABLE', $idLang) && !Configuration::get('AEUC_LABEL_DELIVERY_TIME_OOS', $idLang)) {
                    return '';
                }
                break;
            default:
                return '';
        }

        $product = $param['product'];
        if (is_array($product)) {
            $idProduct = (int) ($product['id_product'] ?? 0);
            $product = $this->remember('product_'.$idProduct, function () use ($idProduct, $idLang) {
                return new Product($idProduct, false, $idLang);
            });
        }
        if (!Validate::isLoadedObject($product)) {
            return '';
        }
        $idProduct = (int) $product->id;
        $smartyVars = [];

        switch ($type) {
            /* "From" label when a combination changes the price */
            case 'before_price':
                if (!$this->hasCombinationPriceImpact($idProduct)) {
                    return '';
                }
                $smartyVars['before_price']['from_str_i18n'] = $this->l('From');
                break;

            /* Specific price label */
            case 'old_price':
                $smartyVars['old_price']['before_str_i18n'] = $this->l('Before');
                break;

            /* Tax incl./excl. and shipping excluded */
            case 'price':
                $smartyVars['price'] = [];
                $needShippingLabel = true;
                if (Configuration::get('AEUC_LABEL_TAX_INC_EXC')) {
                    $smartyVars['price']['tax_str_i18n'] = $this->getTaxLabel();
                    if (isset($param['from']) && $param['from'] == 'blockcart') {
                        $smartyVars['price']['css_class'] = 'aeuc_tax_label_blockcart';
                        $needShippingLabel = false;
                    }
                }
                if ($needShippingLabel && !$product->is_virtual && Configuration::get('AEUC_LABEL_SHIPPING_INC_EXC')) {
                    $linkShipPay = $this->getShipPayLink();
                    if ($linkShipPay) {
                        $smartyVars['ship']['link_ship_pay'] = $linkShipPay;
                        $smartyVars['ship']['ship_str_i18n'] = $this->l('Shipping excluded');
                    }
                }
                break;

            /* Weight on the product page */
            case 'weight':
                if (!(float) $product->weight) {
                    return '';
                }
                $roundedWeight = round((float) $product->weight, (int) Configuration::get('PS_PRODUCT_WEIGHT_PRECISION'));
                $smartyVars['weight']['rounded_weight_str_i18n'] = $roundedWeight.' '.Configuration::get('PS_WEIGHT_UNIT');
                break;

            /* Estimated delivery time */
            case 'after_price':
                if ($product->is_virtual) {
                    return '';
                }
                $isProductAvailable = $this->remember('stock_'.$idProduct, function () use ($idProduct) {
                    return StockAvailable::getQuantityAvailableByProduct($idProduct) >= 1;
                });
                $content = Configuration::get($isProductAvailable ? 'AEUC_LABEL_DELIVERY_TIME_AVAILABLE' : 'AEUC_LABEL_DELIVERY_TIME_OOS', $idLang);
                if (!$content) {
                    return '';
                }
                $smartyVars['after_price']['delivery_str_i18n'] = $content;
                break;
        }

        return $this->dumpHookDisplayProductPriceBlock($smartyVars);
    }

    /**
     * Value that does not change during this request, computed on first use
     *
     * @param string $key
     * @param callable $compute
     *
     * @return mixed
     */
    protected function remember($key, callable $compute)
    {
        if (!array_key_exists($key, $this->requestCache)) {
            $this->requestCache[$key] = $compute();
        }

        return $this->requestCache[$key];
    }

    /**
     * "Tax included" or "Tax excluded" for the visitor
     *
     * @return string
     *
     * @throws PrestaShopException
     */
    protected function getTaxLabel()
    {
        return $this->remember('tax_label', function () {
            $group = new Group((int) $this->context->customer->id_default_group);
            $taxIncluded = Configuration::get('PS_TAX') && $this->context->country->display_tax_label
                && !(Validate::isLoadedObject($group) && $group->price_display_method);

            return $taxIncluded ? $this->l('Tax included') : $this->l('Tax excluded');
        });
    }

    /**
     * Link to the shipping and payment page, opened in a popup
     *
     * @return string Empty when no page is linked
     *
     * @throws PrestaShopException
     */
    protected function getShipPayLink()
    {
        return $this->remember('ship_pay_link', function () {
            $idCms = $this->getLegalPageId(static::LEGAL_SHIP_PAY);
            $cms = $idCms ? $this->getCMSRepository()->i10nFindOneById($idCms, (int) $this->context->language->id, (int) $this->context->shop->id) : null;
            if (!$cms) {
                return '';
            }
            $link = $this->context->link->getCMSLink($cms, $cms->link_rewrite, (bool) Configuration::get('PS_SSL_ENABLED'));

            return $link.(strpos($link, '?') === false ? '?' : '&').'content_only=1';
        });
    }

    /**
     * Whether a combination of the product has another price than the product itself
     *
     * @param int $idProduct
     *
     * @return bool
     *
     * @throws PrestaShopException
     */
    protected function hasCombinationPriceImpact($idProduct)
    {
        return $this->remember('price_impact_'.(int) $idProduct, function () use ($idProduct) {
            return (bool) Db::getInstance(_PS_USE_SQL_SLAVE_)->getValue(
                (new DbQuery())
                    ->select('1')
                    ->from('product_attribute_shop')
                    ->where('id_product = '.(int) $idProduct)
                    ->where('id_shop = '.(int) $this->context->shop->id)
                    ->where('price > 0')
            );
        });
    }

    /**
     * Load the configuration form
     *
     * @return string
     *
     * @throws Core_Foundation_Database_Exception
     * @throws PrestaShopDatabaseException
     * @throws PrestaShopException
     * @throws SmartyException
     */
    public function getContent()
    {
        $themeWarning = null;
        $this->refreshThemeStatus();
        $successBand = $this->_postProcess();
        if ((bool) Configuration::get('AEUC_IS_THEME_COMPLIANT') === false) {
            $missing = '<ul>';
            foreach ($this->missingTemplates as $missingTpl) {
                $missing .= '<li>'.$missingTpl.' '.$this->l('missing').'</li>';
            }
            $missing .= '</ul><br/>';
            $discardWarningLink = $this->context->link->getAdminLink('AdminModules', false).'&configure='.$this->name.'&tab_module='.$this->tab.'&module_name='.$this->name.'&discard_tpl_warn=1'.'&token='.Tools::getAdminTokenLite('AdminModules');
            $missing .= '<a href="'.$discardWarningLink.'" type="button">'.$this->l('Hide this, I know what I am doing.').'</a>';
            $themeWarning = $this->displayWarning($this->l('It seems that your current theme is not compatible with this module, some mandatory templates are missing. It is possible some options may not work as expected.').$missing);

        }

        $this->context->smarty->assign('module_dir', $this->_path);
        $this->context->smarty->assign('errors', $this->errors);
        $this->context->controller->addCSS($this->_path.'views/css/configure.css', 'all');
        // Names of the settings as shown on this page, for the texts that refer to them
        $this->context->smarty->assign([
            'label_pages'    => Translate::getModuleTranslation($this, 'Legal content management', 'legal_cms_manager_form'),
            'label_mails'    => Translate::getModuleTranslation($this, 'Email content inclusion', 'email_attachments_form'),
            'label_features' => $this->l('Features'),
            'label_pdf'      => $this->l('Legal texts as PDF attachment'),
            'label_combined' => $this->l('One PDF for all legal texts'),
        ]);
        // Render all required form for each 'part'
        $formLabelsManager = $this->renderFormLabelsManager();
        $formFeaturesManager = $this->renderFormFeaturesManager();
        $formLegalContentManager = $this->renderFormLegalContentManager();
        $formEmailAttachmentsManager = $this->renderFormEmailAttachmentsManager();

        return $themeWarning.$successBand.$formLabelsManager.$formFeaturesManager.$formLegalContentManager.$formEmailAttachmentsManager.$this->display(__FILE__, 'views/templates/admin/manual.tpl');
    }

    /**
     * @return array|null
     *
     * @throws PrestaShopException
     */
    public function hookAdvancedPaymentOptions()
    {
        $legacyOptions = Hook::exec('displayPaymentEU', [], null, true);
        $newOptions = [];

        Media::addJsDef(
            [
                'aeuc_tos_err_str' => Tools::htmlentitiesUTF8($this->l('You must agree to our Terms of Service before going any further!')),
            ]
        );
        Media::addJsDef(
            [
                'aeuc_submit_err_str' => Tools::htmlentitiesUTF8($this->l('Something went wrong. If the problem persists, please contact us.')),
            ]
        );
        Media::addJsDef(
            [
                'aeuc_no_pay_err_str' => Tools::htmlentitiesUTF8($this->l('Select a payment option first.')),
            ]
        );
        Media::addJsDef(
            [
                'aeuc_virt_prod_err_str' => Tools::htmlentitiesUTF8($this->l('Please check "Revocation of virtual products" box first !')),
            ]
        );
        if ($legacyOptions) {
            foreach ($legacyOptions as $moduleName => $legacyOption) {
                if (!$legacyOption) {
                    continue;
                }

                foreach (Core_Business_Payment_PaymentOption::convertLegacyOption($legacyOption) as $option) {
                    /** @var Core_Business_Payment_PaymentOption $option */
                    $option->setModuleName($moduleName);
                    $toBeCleaned = $option->getForm();
                    if ($toBeCleaned) {
                        $cleaned = str_replace('@hiddenSubmit', '', $toBeCleaned);
                        $option->setForm($cleaned);
                    }
                    $newOptions[] = $option;
                }
            }

            return $newOptions;
        }

        return null;
    }

    /**
     * @param Cart $cart
     *
     * @return bool
     *
     * @throws PrestaShopException
     */
    protected function hasCartVirtualProduct(Cart $cart)
    {
        $products = $cart->getProducts();

        if (!count($products)) {
            return false;
        }

        foreach ($products as $product) {
            if ($product['is_virtual']) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param bool $isOptionActive
     *
     * @throws PrestaShopException
     */
    protected function processAeucLabelRevocationTOS($isOptionActive)
    {
        // Check first if LEGAL_REVOCATION CMS Role has been set before doing anything here
        $cmsRoles = $this->getCMSRoles();

        if ($isOptionActive) {
            if (!$this->getLegalPageId(static::LEGAL_REVOCATION)) {
                $this->errors[] =
                    sprintf($this->l('\'Revocation Terms within ToS\' label cannot be activated unless you associate "%s" role with a CMS Page.'), (string) $cmsRoles[Advancedeucompliance::LEGAL_REVOCATION]);

                return;
            }
            Configuration::updateValue('AEUC_LABEL_REVOCATION_TOS', true);
        } else {
            Configuration::updateValue('AEUC_LABEL_REVOCATION_TOS', false);
        }
    }

    /**
     * This hook is present to maintain backward compatibility
     *
     * @param bool $isOptionActive
     *
     * @throws PrestaShopException
     */
    protected function processAeucLabelRevocationVP($isOptionActive)
    {
        if ($isOptionActive) {
            Configuration::updateValue('AEUC_LABEL_REVOCATION_VP', true);
        } else {
            Configuration::updateValue('AEUC_LABEL_REVOCATION_VP', false);
        }
    }

    /**
     * @param bool $isOptionActive
     *
     * @throws PrestaShopException
     */
    protected function processAeucLabelSpecificPrice($isOptionActive)
    {
        if ($isOptionActive) {
            Configuration::updateValue('AEUC_LABEL_SPECIFIC_PRICE', true);
        } else {
            Configuration::updateValue('AEUC_LABEL_SPECIFIC_PRICE', false);
        }
    }

    /**
     * Get CMS roles
     *
     * @return array
     */
    protected function getCMSRoles()
    {
        return [
            Advancedeucompliance::LEGAL_NOTICE          => $this->l('Legal notice'),
            Advancedeucompliance::LEGAL_CONDITIONS      => $this->l('Terms of Service (ToS)'),
            Advancedeucompliance::LEGAL_REVOCATION      => $this->l('Revocation terms'),
            Advancedeucompliance::LEGAL_REVOCATION_FORM => $this->l('Revocation form'),
            Advancedeucompliance::LEGAL_PRIVACY         => $this->l('Privacy'),
            Advancedeucompliance::LEGAL_ENVIRONMENTAL   => $this->l('Environmental notice'),
            Advancedeucompliance::LEGAL_SHIP_PAY        => $this->l('Shipping and payment'),
        ];
    }

    /**
     * @param bool $isOptionActive
     *
     * @throws PrestaShopException
     */
    protected function processAeucLabelTaxIncExc($isOptionActive)
    {
        Configuration::updateValue('AEUC_LABEL_TAX_INC_EXC', (bool) $isOptionActive);
    }

    /**
     * @param bool $isOptionActive
     *
     * @throws PrestaShopException
     */
    protected function processAeucLabelShippingIncExc($isOptionActive)
    {
        // Check first if LEGAL_SHIP_PAY CMS Role has been set before doing anything here
        $cmsRoles = $this->getCMSRoles();

        if ($isOptionActive) {
            if (!$this->getLegalPageId(static::LEGAL_SHIP_PAY)) {
                $this->errors[] =
                    sprintf(
                        $this->l('Shipping fees label cannot be activated unless you associate "%s" role with a CMS Page'),
                        (string) $cmsRoles[Advancedeucompliance::LEGAL_SHIP_PAY]
                    );

                return;
            }
            Configuration::updateValue('AEUC_LABEL_SHIPPING_INC_EXC', true);
        } else {
            Configuration::updateValue('AEUC_LABEL_SHIPPING_INC_EXC', false);
        }

    }

    /**
     * @param bool $isOptionActive
     *
     * @throws PrestaShopException
     */
    protected function processAeucLabelWeight($isOptionActive)
    {
        Configuration::updateValue('PS_DISPLAY_PRODUCT_WEIGHT', (bool)$isOptionActive);
        Configuration::updateValue('AEUC_LABEL_WEIGHT', (bool)$isOptionActive);
    }

    /**
     * @param bool $isOptionActive
     *
     * @throws PrestaShopException
     */
    protected function processAeucLabelCombinationFrom($isOptionActive)
    {
        Configuration::updateValue('AEUC_LABEL_COMBINATION_FROM', (bool)$isOptionActive);
    }

    /**
     * @throws PrestaShopException
     */
    protected function emptyTemplatesCache()
    {
        $this->_clearCache('product.tpl');
        $this->_clearCache('product-list.tpl');
    }

    /**
     * @param array $smartyVars
     *
     * @return string
     *
     * @throws PrestaShopException
     * @throws SmartyException
     */
    protected function dumpHookDisplayProductPriceBlock(array $smartyVars)
    {
        // A list shows the same few labels for every product: render each one once per request
        return $this->remember('price_block_'.md5(json_encode($smartyVars)), function () use ($smartyVars) {
            $this->context->smarty->assign(['smartyVars' => $smartyVars]);

            return $this->display(__FILE__, 'hookDisplayProductPriceBlock.tpl');
        });
    }

    /**
     * @param bool $isOptionActive
     *
     * @throws PrestaShopDatabaseException
     * @throws PrestaShopException
     */
    protected function processAeucFeatTellAFriend($isOptionActive)
    {
        $stafModule = Module::getInstanceByName('sendtoafriend');
        if ($stafModule) {
            if ($isOptionActive) {
                Configuration::updateValue('AEUC_FEAT_TELL_A_FRIEND', true);
                if ($stafModule->isEnabledForShopContext() === false) {
                    $stafModule->enable();
                }
            } else {
                Configuration::updateValue('AEUC_FEAT_TELL_A_FRIEND', false);
                if ($stafModule->isEnabledForShopContext() === true) {
                    $stafModule->disable();
                }
            }
        }
    }

    /**
     * @param bool $isOptionActive
     *
     * @throws PrestaShopException
     */
    protected function processAeucFeatReorder($isOptionActive)
    {
        Configuration::updateValue('PS_DISALLOW_HISTORY_REORDERING', !$isOptionActive);
    }

    /**
     * @param bool $isOptionActive
     *
     * @throws PrestaShopException
     */
    protected function processAeucFeatAdvPaymentApi($isOptionActive)
    {
        $this->refreshThemeStatus();

        if ($isOptionActive) {
            if (Configuration::get('AEUC_IS_THEME_COMPLIANT')) {
                Configuration::updateValue('PS_ADVANCED_PAYMENT_API', true);
                Configuration::updateValue('AEUC_FEAT_ADV_PAYMENT_API', true);
            } else {
                $this->errors[] = $this->l('It is not possible to enable the "Advanced Checkout Page" as your theme is not compatible with this option.');
            }
        } else {
            Configuration::updateValue('PS_ADVANCED_PAYMENT_API', false);
            Configuration::updateValue('AEUC_FEAT_ADV_PAYMENT_API', false);
        }
    }

    /**
     * @throws PrestaShopException
     *
     */
    protected function refreshThemeStatus()
    {
        Configuration::updateValue('AEUC_IS_THEME_COMPLIANT', (bool)$this->isThemeCompliant());
    }

    /**
     * Save form data.
     *
     * @throws PrestaShopException
     */
    protected function _postProcess()
    {
        $hasProcessedSomething = false;

        $postKeysSwitchable = array_keys(array_merge($this->getConfigFormLabelsManagerValues(), $this->getConfigFormFeaturesManagerValues()));

        $postKeysComplex = [
            'AEUC_legalContentManager',
            'AEUC_emailAttachmentsManager',
            'PS_PRODUCT_WEIGHT_PRECISION',
            'discard_tpl_warn',
        ];

        $i10NInputsReceived = [];
        $receivedValues = Tools::getAllValues();

        foreach (array_keys($receivedValues) as $keyReceived) {
            /* Case its one of form with only switches in it */
            if (in_array($keyReceived, $postKeysSwitchable)) {
                $isOptionActive = Tools::getValue($keyReceived);
                $key = mb_strtolower($keyReceived);
                $key = Tools::toCamelCase($key);

                if (method_exists($this, 'process'.$key)) {
                    $this->{'process'.$key}($isOptionActive);
                    $hasProcessedSomething = true;
                }
                continue;
            }
            /* Case we are on more complex forms */
            if (in_array($keyReceived, $postKeysComplex)) {
                // Clean key
                $key = mb_strtolower($keyReceived);
                $key = Tools::toCamelCase($key, true);

                if (method_exists($this, 'process'.$key)) {
                    $this->{'process'.$key}();
                    $hasProcessedSomething = true;
                }
            }

            /* Case Multi-lang input */
            if (strripos($keyReceived, 'AEUC_LABEL_DELIVERY_TIME_AVAILABLE') !== false) {
                $exploded = explode('_', $keyReceived);
                $count = count($exploded);
                $idLang = (int) $exploded[$count - 1];
                $i10NInputsReceived['AEUC_LABEL_DELIVERY_TIME_AVAILABLE'][$idLang] = $receivedValues[$keyReceived];
            }
            if (strripos($keyReceived, 'AEUC_LABEL_DELIVERY_TIME_OOS') !== false) {
                $exploded = explode('_', $keyReceived);
                $count = count($exploded);
                $idLang = (int) $exploded[$count - 1];
                $i10NInputsReceived['AEUC_LABEL_DELIVERY_TIME_OOS'][$idLang] = $receivedValues[$keyReceived];
            }
            if (strripos($keyReceived, 'AEUC_SHOPPING_CART_TEXT_BEFORE') !== false) {
                $exploded = explode('_', $keyReceived);
                $count = count($exploded);
                $idLang = (int) $exploded[$count - 1];
                $i10NInputsReceived['AEUC_SHOPPING_CART_TEXT_BEFORE'][$idLang] = $receivedValues[$keyReceived];
            }
            if (strripos($keyReceived, 'AEUC_SHOPPING_CART_TEXT_AFTER') !== false) {
                $exploded = explode('_', $keyReceived);
                $count = count($exploded);
                $idLang = (int) $exploded[$count - 1];
                $i10NInputsReceived['AEUC_SHOPPING_CART_TEXT_AFTER'][$idLang] = $receivedValues[$keyReceived];
            }
        }

        if (count($i10NInputsReceived) > 0) {
            $this->processAeucLabelDeliveryTime($i10NInputsReceived);
            $this->processAeucShoppingCartText($i10NInputsReceived);
            $hasProcessedSomething = true;
        }

        if ($hasProcessedSomething) {
            $this->emptyTemplatesCache();

            return (count($this->errors) ? $this->displayError($this->errors) : '').$this->displayConfirmation($this->l('Settings saved successfully!'));
        } else {
            return (count($this->errors) ? $this->displayError($this->errors) : '');
        }
    }

    /**
     * Set values for the inputs.
     *
     * @throws PrestaShopException
     */
    protected function getConfigFormLabelsManagerValues()
    {
        $deliveryTimeAvailableValues = [];
        $deliveryTimeOosValues = [];
        $shoppingCartTextBeforeValues = [];
        $shoppingCartTextAfterValues = [];

        $langs = Language::getLanguages(false, false);

        foreach ($langs as $lang) {
            $tmpIdLang = (int) $lang['id_lang'];
            $deliveryTimeAvailableValues[$tmpIdLang] = Configuration::get('AEUC_LABEL_DELIVERY_TIME_AVAILABLE', $tmpIdLang);
            $deliveryTimeOosValues[$tmpIdLang] = Configuration::get('AEUC_LABEL_DELIVERY_TIME_OOS', $tmpIdLang);
            $shoppingCartTextBeforeValues[$tmpIdLang] = Configuration::get('AEUC_SHOPPING_CART_TEXT_BEFORE', $tmpIdLang);
            $shoppingCartTextAfterValues[$tmpIdLang] = Configuration::get('AEUC_SHOPPING_CART_TEXT_AFTER', $tmpIdLang);
        }

        return [
            'AEUC_LABEL_DELIVERY_TIME_AVAILABLE' => $deliveryTimeAvailableValues,
            'AEUC_LABEL_DELIVERY_TIME_OOS'       => $deliveryTimeOosValues,
            'AEUC_LABEL_SPECIFIC_PRICE'          => Configuration::get('AEUC_LABEL_SPECIFIC_PRICE'),
            'AEUC_LABEL_TAX_INC_EXC'             => Configuration::get('AEUC_LABEL_TAX_INC_EXC'),
            'AEUC_LABEL_WEIGHT'                  => Configuration::get('AEUC_LABEL_WEIGHT'),
            'AEUC_LABEL_REVOCATION_TOS'          => Configuration::get('AEUC_LABEL_REVOCATION_TOS'),
            'AEUC_LABEL_REVOCATION_VP'           => Configuration::get('AEUC_LABEL_REVOCATION_VP'),
            'AEUC_LABEL_SHIPPING_INC_EXC'        => Configuration::get('AEUC_LABEL_SHIPPING_INC_EXC'),
            'AEUC_LABEL_COMBINATION_FROM'        => Configuration::get('AEUC_LABEL_COMBINATION_FROM'),
            'AEUC_SHOPPING_CART_TEXT_BEFORE'     => $shoppingCartTextBeforeValues,
            'AEUC_SHOPPING_CART_TEXT_AFTER'      => $shoppingCartTextAfterValues,
            'PS_PRODUCT_WEIGHT_PRECISION'        => Configuration::get('PS_PRODUCT_WEIGHT_PRECISION'),
        ];
    }

    /**
     * Set values for the inputs.
     *
     * @throws PrestaShopException
     */
    protected function getConfigFormFeaturesManagerValues()
    {
        return [
            'AEUC_FEAT_TELL_A_FRIEND'   => Configuration::get('AEUC_FEAT_TELL_A_FRIEND'),
            'AEUC_FEAT_REORDER'         => !Configuration::get('PS_DISALLOW_HISTORY_REORDERING'),
            'AEUC_FEAT_ADV_PAYMENT_API' => Configuration::get('AEUC_FEAT_ADV_PAYMENT_API'),
            'PS_ATCP_SHIPWRAP'          => Configuration::get('PS_ATCP_SHIPWRAP'),
            'AEUC_MAIL_PDF'             => Configuration::get('AEUC_MAIL_PDF'),
            'AEUC_MAIL_PDF_COMBINED'    => Configuration::get('AEUC_MAIL_PDF_COMBINED'),
        ];
    }

    /**
     * @param array $i10NInputs
     *
     * @throws PrestaShopException
     */
    protected function processAeucLabelDeliveryTime(array $i10NInputs)
    {
        if (isset($i10NInputs['AEUC_LABEL_DELIVERY_TIME_AVAILABLE'])) {
            Configuration::updateValue('AEUC_LABEL_DELIVERY_TIME_AVAILABLE', $i10NInputs['AEUC_LABEL_DELIVERY_TIME_AVAILABLE']);
        }
        if (isset($i10NInputs['AEUC_LABEL_DELIVERY_TIME_OOS'])) {
            Configuration::updateValue('AEUC_LABEL_DELIVERY_TIME_OOS', $i10NInputs['AEUC_LABEL_DELIVERY_TIME_OOS']);
        }
    }

    /**
     * @param array $i10NInputs
     * @throws PrestaShopException
     */
    protected function processAeucShoppingCartText(array $i10NInputs)
    {
        if (isset($i10NInputs['AEUC_SHOPPING_CART_TEXT_BEFORE'])) {
            Configuration::updateValue('AEUC_SHOPPING_CART_TEXT_BEFORE', $i10NInputs['AEUC_SHOPPING_CART_TEXT_BEFORE']);
        }
        if (isset($i10NInputs['AEUC_SHOPPING_CART_TEXT_AFTER'])) {
            Configuration::updateValue('AEUC_SHOPPING_CART_TEXT_AFTER', $i10NInputs['AEUC_SHOPPING_CART_TEXT_AFTER']);
        }
    }

    /**
     * Create the form that will let user choose all the wording options
     *
     * @throws PrestaShopException
     * @throws SmartyException
     */
    protected function renderFormLabelsManager()
    {
        $helper = new HelperForm();

        $helper->show_toolbar = false;
        $helper->table = $this->table;
        $helper->module = $this;
        $helper->default_form_language = $this->context->language->id;
        $helper->allow_employee_form_lang = Configuration::get('PS_BO_ALLOW_EMPLOYEE_FORM_LANG', 0);

        $helper->identifier = $this->identifier;
        $helper->submit_action = 'submitAEUC_labelsManager';
        $helper->currentIndex = $this->context->link->getAdminLink('AdminModules', false).'&configure='.$this->name.'&tab_module='.$this->tab.'&module_name='.$this->name.'&token='.Tools::getAdminTokenLite('AdminModules');
        $helper->token = Tools::getAdminTokenLite('AdminModules');

        $helper->tpl_vars = [
            'fields_value' => $this->getConfigFormLabelsManagerValues(),
            /* Add values for your inputs */
            'languages'    => $this->getFormLanguages(),
            'id_language'  => $this->context->language->id,
        ];

        return $helper->generateForm([$this->getConfigFormLabelsManager()]);
    }

    /**
     * Create the structure of your form.
     *
     * @throws PrestaShopException
     */
    protected function getConfigFormLabelsManager()
    {
        return [
            'form' => [
                'legend' => [
                    'title' => $this->l('Labels'),
                    'icon'  => 'icon-tags',
                ],
                'input'  => [
                    [
                        'type'  => 'text',
                        'lang'  => true,
                        'label' => $this->l('Estimated delivery time label (available products)'),
                        'name'  => 'AEUC_LABEL_DELIVERY_TIME_AVAILABLE',
                        'desc'  => $this->l('Indicate the estimated delivery time for your in-stock products. Leave the field empty to disable.'),
                    ],
                    [
                        'type'  => 'text',
                        'lang'  => true,
                        'label' => $this->l('Estimated delivery time label (out-of-stock products)'),
                        'name'  => 'AEUC_LABEL_DELIVERY_TIME_OOS',
                        'desc'  => $this->l('Indicate the estimated delivery time for your out-of-stock products. Leave the field empty to disable.'),
                    ],
                    [
                        'type'    => 'switch',
                        'label'   => $this->l('\'Before\' Base price label'),
                        'name'    => 'AEUC_LABEL_SPECIFIC_PRICE',
                        'is_bool' => true,
                        'desc'    => $this->l('When a product is on sale, displays the base price with a \'Before\' label.'),
                        'values'  => [
                            [
                                'id'    => 'active_on',
                                'value' => true,
                                'label' => $this->l('Enabled'),
                            ],
                            [
                                'id'    => 'active_off',
                                'value' => false,
                                'label' => $this->l('Disabled'),
                            ],
                        ],
                    ],
                    [
                        'type'    => 'switch',
                        'label'   => $this->l('Tax \'inc./excl.\' label'),
                        'name'    => 'AEUC_LABEL_TAX_INC_EXC',
                        'is_bool' => true,
                        'desc'    => $this->l('Display whether the tax is included next to the product price (\'Tax included/excluded\' label).'),
                        'values'  => [
                            [
                                'id'    => 'active_on',
                                'value' => true,
                                'label' => $this->l('Enabled'),
                            ],
                            [
                                'id'    => 'active_off',
                                'value' => false,
                                'label' => $this->l('Disabled'),
                            ],
                        ],
                    ],
                    [
                        'type'    => 'switch',
                        'label'   => $this->l('Shipping fees \'Inc./Excl.\' label'),
                        'name'    => 'AEUC_LABEL_SHIPPING_INC_EXC',
                        'is_bool' => true,
                        'desc'    => $this->l(
                            'Display whether the shipping fees are included, next to the product price (\'Shipping included / excluded\').'),
                        'hint'    => $this->l('If enabled, make sure the Shipping terms are associated with a CMS page below (Legal Content Management). The label will link to this content.'),
                        'values'  => [
                            [
                                'id'    => 'active_on',
                                'value' => true,
                                'label' => $this->l('Enabled'),
                            ],
                            [
                                'id'    => 'active_off',
                                'value' => false,
                                'label' => $this->l('Disabled'),
                            ],
                        ],
                    ],
                    [
                        'type'    => 'switch',
                        'label'   => $this->l(
                            'Product weight label'),
                        'name'    => 'AEUC_LABEL_WEIGHT',
                        'is_bool' => true,

                        'desc'   => $this->l('Display the weight of a product (when information is available)'),
                        'values' => [
                            [
                                'id'    => 'active_on',
                                'value' => true,
                                'label' => $this->l('Enabled'),
                            ],
                            [
                                'id'    => 'active_off',
                                'value' => false,
                                'label' => $this->l('Disabled'),
                            ],
                        ],
                    ],
                    [
                        'type'  => 'text',
                        'label' => $this->l('Decimals for product weight'),
                        'name'  => 'PS_PRODUCT_WEIGHT_PRECISION',
                        'desc'  => sprintf(
                            $this->l('Choose how many decimals to display for the product weight (e.g: 1 %s with 0 decimal, or 1.01 %s with 2 decimals)'),
                            Configuration::get('PS_WEIGHT_UNIT'),
                            Configuration::get('PS_WEIGHT_UNIT')
                        ),
                        'hint'  => $this->l('This value must be positive.'),
                    ],
                    [
                        'type'    => 'switch',
                        'label'   => $this->l('Revocation Terms within ToS'),
                        'name'    => 'AEUC_LABEL_REVOCATION_TOS',
                        'is_bool' => true,
                        'desc'    => $this->l('Include content from the Revocation Terms CMS page within the Terms of Services (ToS).'),
                        'hint'    => $this->l('If enabled, make sure the Revocation Terms are associated with a CMS page below (Legal Content Management).'),
                        'disable' => true,
                        'values'  => [
                            [
                                'id'    => 'active_on',
                                'value' => true,
                                'label' => $this->l('Enabled'),
                            ],
                            [
                                'id'    => 'active_off',
                                'value' => false,
                                'label' => $this->l('Disabled'),
                            ],
                        ],
                    ],
                    [
                        'type'    => 'switch',
                        'label'   => $this->l('Revocation for virtual products'),
                        'name'    => 'AEUC_LABEL_REVOCATION_VP',
                        'is_bool' => true,
                        'desc'    => $this->l('Add a mandatory checkbox when the cart contains a virtual product. Use it to ensure customers are aware that a virtual product cannot be returned.'),
                        'disable' => true,
                        'values'  => [
                            [
                                'id'    => 'active_on',
                                'value' => true,
                                'label' => $this->l('Enabled'),
                            ],
                            [
                                'id'    => 'active_off',
                                'value' => false,
                                'label' => $this->l('Disabled'),
                            ],
                        ],
                    ],
                    [
                        'type'    => 'switch',
                        'label'   => $this->l('\'From\' price label (when combinations)'),
                        'name'    => 'AEUC_LABEL_COMBINATION_FROM',
                        'is_bool' => true,
                        'desc'    => $this->l('Display a \'From\' label before the price on products with combinations.'),
                        'hint'    => $this->l('As prices can vary from a combination to another, this label indicates that the final price may be higher.'),
                        'disable' => true,
                        'values'  => [
                            [
                                'id'    => 'active_on',
                                'value' => true,
                                'label' => $this->l('Enabled'),
                            ],
                            [
                                'id'    => 'active_off',
                                'value' => false,
                                'label' => $this->l('Disabled'),
                            ],
                        ],
                    ],
                    [
                        'type'  => 'textarea',
                        'lang'  => true,
                        'label' => $this->l('Upper shopping cart text'),
                        'name'  => 'AEUC_SHOPPING_CART_TEXT_BEFORE',
                        'desc'  => $this->l('Add a custom text above the shopping cart summary.'),
                    ],
                    [
                        'type'  => 'textarea',
                        'lang'  => true,
                        'label' => $this->l('Lower shopping cart text'),
                        'name'  => 'AEUC_SHOPPING_CART_TEXT_AFTER',
                        'desc'  => $this->l('Add a custom text at the bottom of the shopping cart summary.'),
                    ],

                ],
                'submit' => [
                    'title' => $this->l('Save'),
                ],
            ],
        ];
    }

    /**
     * Create the form that will let user choose all the wording options
     *
     * @throws PrestaShopException
     * @throws SmartyException
     */
    protected function renderFormFeaturesManager()
    {
        $helper = new HelperForm();

        $helper->show_toolbar = false;
        $helper->table = $this->table;
        $helper->module = $this;
        $helper->default_form_language = $this->context->language->id;
        $helper->allow_employee_form_lang = Configuration::get('PS_BO_ALLOW_EMPLOYEE_FORM_LANG', 0);

        $helper->identifier = $this->identifier;
        $helper->submit_action = 'submitAEUC_featuresManager';
        $helper->currentIndex = $this->context->link->getAdminLink('AdminModules', false).'&configure='.$this->name.'&tab_module='.$this->tab.'&module_name='.$this->name;
        $helper->token = Tools::getAdminTokenLite('AdminModules');

        $helper->tpl_vars = [
            'fields_value' => $this->getConfigFormFeaturesManagerValues(),
            /* Add values for your inputs */
            'languages'    => $this->getFormLanguages(),
            'id_language'  => $this->context->language->id,
        ];

        return $helper->generateForm([$this->getConfigFormFeaturesManager()]);
    }

    /**
     * Create the structure of your form.
     *
     * @return array[]
     */
    protected function getConfigFormFeaturesManager()
    {
        return [
            'form' => [
                'legend' => [
                    'title' => $this->l('Features'),
                    'icon'  => 'icon-cogs',
                ],
                'input'  => [
                    [
                        'type'    => 'switch',
                        'label'   => $this->l('Enable \'Tell A Friend\' feature'),
                        'name'    => 'AEUC_FEAT_TELL_A_FRIEND',
                        'is_bool' => true,
                        'desc'    => $this->l('Make sure you comply with your local legislation before enabling: the emails sent by this feature can be considered as unsolicited commercial emails.'),
                        'hint'    => $this->l('If enabled, the \'Send to a Friend\' module allows customers to send to a friend an email with a link to a product\'s page.'),
                        'values'  => [
                            [
                                'id'    => 'active_on',
                                'value' => true,
                                'label' => $this->l('Enabled'),
                            ],
                            [
                                'id'    => 'active_off',
                                'value' => false,
                                'label' => $this->l('Disabled'),
                            ],
                        ],
                    ],
                    [
                        'type'    => 'switch',
                        'label'   => $this->l('Enable \'Reordering\' feature'),
                        'hint'    => $this->l('If enabled, the \'Reorder\' option allows customers to reorder in one click from their Order History page.'),
                        'name'    => 'AEUC_FEAT_REORDER',
                        'is_bool' => true,
                        'desc'    => $this->l('Make sure you comply with your local legislation before enabling: it can be considered as unsolicited goods.'),
                        'values'  => [
                            [
                                'id'    => 'active_on',
                                'value' => true,
                                'label' => $this->l('Enabled'),
                            ],
                            [
                                'id'    => 'active_off',
                                'value' => false,
                                'label' => $this->l('Disabled'),
                            ],
                        ],
                    ],
                    [
                        'type'    => 'switch',
                        'label'   => $this->l('Enable \'Advanced checkout page\''),
                        'hint'    => $this->l('The advanced checkout page displays the following sections: payment methods, address summary, ToS agreement, cart summary, and an \'Order with Obligation to Pay\' button.'),
                        'name'    => 'AEUC_FEAT_ADV_PAYMENT_API',
                        'is_bool' => true,
                        'desc'    => $this->l('To address some of the latest European legal requirements, the advanced checkout page displays additional information (terms of service, payment methods, etc) as a single page.'),
                        'values'  => [
                            [
                                'id'    => 'active_on',
                                'value' => true,
                                'label' => $this->l('Enabled'),
                            ],
                            [
                                'id'    => 'active_off',
                                'value' => false,
                                'label' => $this->l('Disabled'),
                            ],
                        ],
                    ],
                    [
                        'type'    => 'switch',
                        'label'   => $this->l('Legal texts as PDF attachment'),
                        'name'    => 'AEUC_MAIL_PDF',
                        'is_bool' => true,
                        'desc'    => $this->l('Attach the legal texts to the emails as PDF files. When disabled, the texts are added at the bottom of the email.'),
                        'values'  => [
                            [
                                'id'    => 'active_on',
                                'value' => true,
                                'label' => $this->l('Enabled'),
                            ],
                            [
                                'id'    => 'active_off',
                                'value' => false,
                                'label' => $this->l('Disabled'),
                            ],
                        ],
                    ],
                    [
                        'type'    => 'switch',
                        'label'   => $this->l('One PDF for all legal texts'),
                        'name'    => 'AEUC_MAIL_PDF_COMBINED',
                        'is_bool' => true,
                        'desc'    => $this->l('Puts all texts of an email in one PDF file, each on a new page and the revocation form last. When disabled, every text is a separate file.'),
                        'values'  => [
                            [
                                'id'    => 'active_on',
                                'value' => true,
                                'label' => $this->l('Enabled'),
                            ],
                            [
                                'id'    => 'active_off',
                                'value' => false,
                                'label' => $this->l('Disabled'),
                            ],
                        ],
                    ],
                    [
                        'type'    => 'switch',
                        'label'   => $this->l('Proportionate tax for shipping and wrapping'),
                        'name'    => 'PS_ATCP_SHIPWRAP',
                        'is_bool' => true,
                        'desc'    => $this->l('When enabled, tax for shipping and wrapping costs will be calculated proportionate to taxes applying to the products in the cart.'),
                        'values'  => [
                            [
                                'id'    => 'active_on',
                                'value' => true,
                                'label' => $this->l('Enabled'),
                            ],
                            [
                                'id'    => 'active_off',
                                'value' => false,
                                'label' => $this->l('Disabled'),
                            ],
                        ],
                    ],
                ],
                'submit' => [
                    'title' => $this->l('Save'),
                ],
            ],
        ];
    }

    /**
     * Create the form that will let user manage his legal page trough "CMS" feature
     *
     * @return string
     *
     * @throws PrestaShopDatabaseException
     * @throws PrestaShopException
     * @throws SmartyException
     */
    protected function renderFormLegalContentManager()
    {
        $cmsRolesAeuc = $this->getCMSRoles();
        $cmsRepository = $this->getCMSRepository();
        $cmsRoleRepository = $this->getCMSRoleRepository();
        $cmsRoles = $cmsRoleRepository->findByName(array_keys($cmsRolesAeuc));
        $cmsRolesAssoc = [];
        $idLang = (int)Context::getContext()->employee->id_lang;
        $idShop = (int)Context::getContext()->shop->id;
        $isShopSpecific = $this->isShopSpecificContext();

        foreach ($cmsRoles as $cmsRole) {
            $cmsRolesAssoc[(int) $cmsRole->id] = [
                'id_cms'     => (int) ($isShopSpecific ? Configuration::get(static::SHOP_PAGE_PREFIX.$cmsRole->name) : $cmsRole->id_cms),
                'role_title' => (string) $cmsRolesAeuc[$cmsRole->name],
            ];
        }

        $cmsPages = $cmsRepository->i10nFindAll($idLang, $idShop);
        $fakeObject = new stdClass();
        $fakeObject->id = 0;
        $fakeObject->meta_title = $isShopSpecific ? $this->l('-- Same page as for all shops --') : $this->l('-- Select associated CMS page --');
        $cmsPages[-1] = $fakeObject;
        unset($fakeObject);

        $this->context->smarty->assign(
            [
                'cms_roles_assoc' => $cmsRolesAssoc,
                'cms_pages'       => $cmsPages,
                'shop_specific'   => $isShopSpecific,
                'form_action'     => $this->context->link->getAdminLink('AdminModules').'&configure='.$this->name,
                'add_cms_link'    => $this->context->link->getAdminLink('AdminCmsContent'),
            ]
        );

        return $this->display(__FILE__, 'views/templates/admin/legal_cms_manager_form.tpl');
    }

    /**
     * @return string
     * @throws PrestaShopDatabaseException
     * @throws PrestaShopException
     * @throws SmartyException
     */
    protected function renderFormEmailAttachmentsManager()
    {
        $cmsRolesAeuc = $this->getCMSRoles();
        $cmsRoleRepository = $this->getCMSRoleRepository();
        if (!$this->addMissingMails()) {
            $this->errors[] = $this->l('The list of emails could not be updated.');
        }
        $cmsRolesAssociated = [];
        foreach ($cmsRoleRepository->findByName(array_keys($cmsRolesAeuc)) as $role) {
            if ($role->id_cms || $this->hasShopPage($role->name)) {
                $cmsRolesAssociated[] = $role;
            }
        }
        $legalOptions = [];
        $cleanedMailsNames = [];

        foreach ($cmsRolesAssociated as $role) {
            $listIdMailAssoc = AeucCMSRoleEmailEntity::getIdEmailFromCMSRoleId((int) $role->id);
            $cleanList = [];

            foreach ($listIdMailAssoc as $listIdMailAssocItem) {
                $cleanList[] = $listIdMailAssocItem['id_mail'];
            }

            $legalOptions[$role->name] = [
                'name'               => $cmsRolesAeuc[$role->name],
                'id'                 => $role->id,
                'list_id_mail_assoc' => $cleanList,
            ];
        }

        foreach (AeucEmailEntity::getAll() as $email) {
            $cleanedMailsNames[] = $email;
        }
        usort($cleanedMailsNames, function ($a, $b) {
            return strcasecmp($a['display_name'], $b['display_name']);
        });

        $this->context->smarty->assign(
            [
                'has_assoc'       => $cmsRolesAssociated,
                'mails_available' => $cleanedMailsNames,
                'legal_options'   => $legalOptions,
                'multistore'      => Shop::isFeatureActive(),
                'form_action'     => $this->context->link->getAdminLink('AdminModules').'&configure='.$this->name,
            ]
        );

        // Insert JS in the page
        $this->context->controller->addJS(($this->_path).'views/js/email_attachement.js');

        return $this->display(__FILE__, 'views/templates/admin/email_attachments_form.tpl');
    }

    /**
     * @param string $roleName One of the LEGAL_* constants
     *
     * @return bool True when at least one shop or shop group has its own page for this role
     *
     * @throws PrestaShopException
     */
    protected function hasShopPage($roleName)
    {
        return (bool) Db::getInstance()->getValue(
            (new DbQuery())
                ->select('COUNT(*)')
                ->from('configuration')
                ->where('`name` = \''.pSQL(static::SHOP_PAGE_PREFIX.$roleName).'\'')
                ->where('`value` > 0')
        );
    }

    /**
     * @param int $optionValue
     * @throws PrestaShopException
     */
    protected function processPsProductWeightPrecision($optionValue)
    {
        $optionValue = (int) $optionValue;

        /* Avoid negative values */
        if ($optionValue < 0) {
            $optionValue = 0;
        }

        Configuration::updateValue('PS_PRODUCT_WEIGHT_PRECISION', (int) $optionValue);
    }

    /**
     * @throws PrestaShopDatabaseException
     * @throws PrestaShopException
     */
    protected function processAeucEmailAttachmentsManager()
    {
        $jsonAttachAssoc = json_decode(Tools::getValue('emails_attach_assoc'));

        // An empty list is valid: it removes the last link
        if (!is_array($jsonAttachAssoc)) {
            $this->errors[] = $this->l('Failed to associate CMS content with an email template.');

            return;
        }

        // Empty previous assoc to make new ones
        AeucCMSRoleEmailEntity::truncate();

        foreach ($jsonAttachAssoc as $assoc) {
            $assocObj = new AeucCMSRoleEmailEntity();
            $assocObj->id_mail = $assoc->id_mail;
            $assocObj->id_cms_role = $assoc->id_cms_role;

            if (!$assocObj->save()) {
                $this->errors[] = $this->l('Failed to associate CMS content with an email template.');
            }
        }
    }

    /**
     * @throws PrestaShopException
     */
    protected function processDiscardTplWarn()
    {
        Configuration::updateValue('AEUC_IS_THEME_COMPLIANT', true);
    }

    /**
     * @param bool $isOptionActive
     *
     * @return void
     *
     * @throws PrestaShopException
     */
    protected function processAeucMailPdf($isOptionActive)
    {
        Configuration::updateValue('AEUC_MAIL_PDF', (bool) $isOptionActive);
    }

    /**
     * @param bool $isOptionActive
     *
     * @return void
     *
     * @throws PrestaShopException
     */
    protected function processAeucMailPdfCombined($isOptionActive)
    {
        Configuration::updateValue('AEUC_MAIL_PDF_COMBINED', (bool) $isOptionActive);
    }

    /**
     * @param bool $isOptionActive
     * @throws PrestaShopException
     */
    protected function processPsAtcpShipWrap($isOptionActive)
    {
        Configuration::updateValue('PS_ATCP_SHIPWRAP', $isOptionActive);
    }

    /**
     * @throws Core_Foundation_Database_Exception
     * @throws PrestaShopDatabaseException
     * @throws PrestaShopException
     */
    protected function processAeucLegalContentManager()
    {
        $postedValues = Tools::getAllValues();
        $cmsRoleRepository = $this->getCMSRoleRepository();

        foreach ($postedValues as $keyName => $assocCmsId) {
            if (strpos($keyName, 'CMSROLE_') !== false) {
                $explodedKeyName = explode('_', $keyName);
                /** @var CMSRole $cmsRole */
                $cmsRole = $cmsRoleRepository->findOne((int) $explodedKeyName[1]);
                if ($this->isShopSpecificContext()) {
                    Configuration::updateValue(static::SHOP_PAGE_PREFIX.$cmsRole->name, (int) $assocCmsId);
                    continue;
                }
                $cmsRole->id_cms = (int) $assocCmsId;
                $cmsRole->update();
            }
        }
        unset($cmsRole);
    }

    /**
     * @return Core_Business_CMS_CMSRepository
     *
     * @throws PrestaShopException
     */
    protected function getCMSRepository()
    {
        return $this->entityManager->getRepository('CMS');
    }

    /**
     * @return Core_Business_CMS_CMSRoleRepository
     *
     * @throws PrestaShopException
     */
    protected function getCMSRoleRepository()
    {
        return $this->entityManager->getRepository('CMSRole');
    }

    /**
     * @return array
     *
     * @throws PrestaShopException
     */
    protected function getFormLanguages()
    {
        /** @var AdminController $controller */
        $controller = $this->context->controller;
        return $controller->getLanguages();
    }
}
