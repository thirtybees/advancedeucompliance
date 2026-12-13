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
 * Turns a CMS page into a PDF file that can be attached to an e-mail
 */
class LegalPdf extends PDFGenerator
{
    const TEMPLATE_DIR = __DIR__.'/../views/templates/pdf/';
    const MAX_LOGO_HEIGHT = 60;

    /**
     * @param CMS $page CMS page in one language
     * @param int $idLang
     * @param int $idShop
     * @param Smarty $smarty
     *
     * @return string PDF file content
     *
     * @throws PrestaShopException
     * @throws SmartyException
     */
    public static function fromPage($page, $idLang, $idShop, $smarty)
    {
        // Images are left out: the PDF library would download them while the customer waits for the order
        $content = preg_replace('/<img\b[^>]*>/i', '', Tools::purifyHTML($page->content));
        $language = new Language($idLang);
        $idShopGroup = (int) Shop::getGroupFromShop($idShop);

        $smarty->assign([
            'aeuc_logo'      => static::getLogo($idShopGroup, $idShop),
            'aeuc_shop_name' => Configuration::get('PS_SHOP_NAME', null, $idShopGroup, $idShop),
            'aeuc_title'     => stripos($content, '<h1') === false ? $page->meta_title : '',
            'aeuc_content'   => $content,
        ]);

        $pdf = new static();
        $pdf->setFontForLang($language->iso_code);
        $pdf->setRTL((bool) $language->is_rtl);
        $pdf->SetTitle($page->meta_title);
        $pdf->startPageGroup();
        $pdf->createHeader($smarty->fetch(static::TEMPLATE_DIR.'legal_header.tpl'));
        $pdf->createFooter('');
        $pdf->createPagination($smarty->fetch(static::TEMPLATE_DIR.'legal_pagination.tpl'));
        $pdf->createContent($smarty->fetch(static::TEMPLATE_DIR.'legal_content.tpl'));
        $pdf->writePage();

        return $pdf->render('legal.pdf', false);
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
