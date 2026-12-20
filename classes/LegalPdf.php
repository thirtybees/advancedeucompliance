<?php
/**
 * Copyright (C) 2026 thirty bees
 *
 * NOTICE OF LICENSE
 *
 * This source file is subject to the Academic Free License (AFL 3.0)
 * that is bundled with this package in the file LICENSE.txt.
 * It is also available through the world-wide-web at this URL:
 * https://opensource.org/licenses/afl-3.0.php
 *
 * @author    thirty bees <modules@thirtybees.com>
 * @copyright 2026 thirty bees
 * @license   https://opensource.org/licenses/afl-3.0.php  Academic Free License (AFL 3.0)
 */

namespace AdvancedEUComplianceModule;

use CMS;
use Configuration;
use Language;
use PDFGenerator;
use PrestaShopException;
use Shop;
use Smarty;
use SmartyException;
use Tools;

if (!defined('_TB_VERSION_')) {
    exit;
}

/**
 * Class LegalPdf
 *
 * Turns CMS pages into a PDF file that can be attached to an e-mail
 */
class LegalPdf extends PDFGenerator
{
    const TEMPLATE_DIR = __DIR__.'/../views/templates/pdf/';
    const MAX_LOGO_HEIGHT = 60;

    /**
     * Every page starts on a new sheet with its own page numbers, so one text can be printed on its own
     *
     * @param CMS[] $pages At least one page, with id_lang set to the language of its text
     * @param int $idShop
     * @param Smarty $smarty
     *
     * @return string PDF file content
     *
     * @throws PrestaShopException
     * @throws SmartyException
     */
    public static function fromPages(array $pages, $idShop, $smarty)
    {
        $pdf = new static();
        $pdf->SetTitle(reset($pages)->meta_title);
        foreach ($pages as $page) {
            $pdf->addText($page, $idShop, $smarty);
        }

        return $pdf->render('legal.pdf', false);
    }

    /**
     * @param CMS $page
     * @param int $idShop
     * @param Smarty $smarty
     *
     * @return void
     *
     * @throws PrestaShopException
     * @throws SmartyException
     */
    protected function addText($page, $idShop, $smarty)
    {
        // Images are left out: the PDF library would download them while the customer waits for the order
        $content = preg_replace('/<img\b[^>]*>/i', '', Tools::purifyHTML($page->content));
        $language = new Language((int) $page->id_lang);
        $idShopGroup = (int) Shop::getGroupFromShop($idShop);

        $smarty->assign([
            'aeuc_logo'      => static::getLogo($idShopGroup, $idShop),
            'aeuc_shop_name' => Configuration::get('PS_SHOP_NAME', null, $idShopGroup, $idShop),
            'aeuc_title'     => stripos($content, '<h1') === false ? $page->meta_title : '',
            'aeuc_content'   => $content,
        ]);

        $this->setFontForLang($language->iso_code);
        $this->setRTL((bool) $language->is_rtl);
        $this->startPageGroup();
        $this->createHeader($smarty->fetch(static::TEMPLATE_DIR.'legal_header.tpl'));
        $this->createFooter('');
        $this->createPagination($smarty->fetch(static::TEMPLATE_DIR.'legal_pagination.tpl'));
        $this->createContent($smarty->fetch(static::TEMPLATE_DIR.'legal_content.tpl'));
        $firstPage = $this->getPage() + 1;
        $this->writePage();
        $this->Bookmark($page->meta_title, 0, 0, $firstPage);
    }

    /**
     * The PDF library ends the whole request on an error. This would break the checkout, so throw instead.
     *
     * @param string $msg
     *
     * @return void
     *
     * @throws PrestaShopException
     */
    public function Error($msg)
    {
        throw new PrestaShopException('PDF error: '.$msg);
    }

    /**
     * @param int $idShopGroup
     * @param int $idShop
     *
     * @return array|null Path, width and height of the invoice logo, or of the shop logo
     *
     * @throws PrestaShopException
     */
    protected static function getLogo($idShopGroup, $idShop)
    {
        foreach (['PS_LOGO_INVOICE', 'PS_LOGO'] as $key) {
            $file = Configuration::get($key, null, $idShopGroup, $idShop);
            $size = $file && is_file(_PS_IMG_DIR_.$file) ? getimagesize(_PS_IMG_DIR_.$file) : false;
            if ($size && in_array($size[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_GIF])) {
                $scale = min(1, static::MAX_LOGO_HEIGHT / $size[1]);

                return [
                    'path'   => _PS_IMG_DIR_.$file,
                    'width'  => (int) ($size[0] * $scale),
                    'height' => (int) ($size[1] * $scale),
                ];
            }
        }

        return null;
    }
}
