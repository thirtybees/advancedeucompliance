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
     * Folder with the PDF files that were made before, see fromPages()
     */
    const CACHE_DIR = _PS_CACHE_DIR_.'advancedeucompliance/';

    /**
     * Files that were not used for this many days are removed when a new file is made
     */
    const CACHE_DAYS = 30;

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
        // The order confirmation is sent while the customer waits: make a PDF only when one of its texts,
        // the logo, the shop name or this code has changed, and use the file made before otherwise
        $idShopGroup = (int) Shop::getGroupFromShop($idShop);
        $logo = static::getLogo($idShopGroup, $idShop);
        $key = [
            filemtime(__FILE__),
            filemtime(static::TEMPLATE_DIR.'legal_header.tpl'),
            filemtime(static::TEMPLATE_DIR.'legal_content.tpl'),
            filemtime(static::TEMPLATE_DIR.'legal_pagination.tpl'),
            $logo ? [$logo, filemtime($logo['path'])] : null,
            Configuration::get('PS_SHOP_NAME', null, $idShopGroup, $idShop),
        ];
        foreach ($pages as $page) {
            $key[] = [(int) $page->id, (int) $page->id_lang, $page->meta_title, $page->content];
        }
        $file = static::CACHE_DIR.md5(json_encode($key)).'.pdf';
        if (is_file($file)) {
            touch($file);

            return file_get_contents($file);
        }

        $content = static::make($pages, $idShop, $smarty);
        static::store($file, $content);

        return $content;
    }

    /**
     * @param CMS[] $pages
     * @param int $idShop
     * @param Smarty $smarty
     *
     * @return string PDF file content
     *
     * @throws PrestaShopException
     * @throws SmartyException
     */
    protected static function make(array $pages, $idShop, $smarty)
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
     * Keep a new PDF for the next mail and remove the files that were not used for a while
     *
     * A file that cannot be written only costs time on the next mail, so the mail goes out anyway.
     *
     * @param string $file
     * @param string $content
     *
     * @return void
     */
    protected static function store($file, $content)
    {
        if (!is_dir(static::CACHE_DIR) && !mkdir(static::CACHE_DIR, 0755, true) && !is_dir(static::CACHE_DIR)) {
            trigger_error('Legal text PDF cache folder '.static::CACHE_DIR.' cannot be created', E_USER_WARNING);

            return;
        }
        foreach (glob(static::CACHE_DIR.'*.pdf') ?: [] as $old) {
            if (filemtime($old) < time() - static::CACHE_DAYS * 86400) {
                unlink($old);
            }
        }
        // Write to a temporary name first, so a mail sent at the same moment never reads half a file
        $tmp = $file.'.'.getmypid().'.tmp';
        if (file_put_contents($tmp, $content) === false || !rename($tmp, $file)) {
            trigger_error('Legal text PDF '.$file.' cannot be written', E_USER_WARNING);
        }
    }

    /**
     * Remove all PDF files that were made before
     *
     * @return void
     */
    public static function clearCache()
    {
        foreach (glob(static::CACHE_DIR.'*') ?: [] as $file) {
            unlink($file);
        }
        if (is_dir(static::CACHE_DIR)) {
            rmdir(static::CACHE_DIR);
        }
    }

    /**
     * Same fonts as the core, but only with the characters the text uses
     *
     * The core embeds the whole font, for English and some other languages about 450 kB in every file.
     *
     * @param string $isoLang
     *
     * @return void
     */
    public function setFontForLang($isoLang)
    {
        $this->font = $this->font_by_lang[$isoLang] ?? static::DEFAULT_FONT;
        $this->setHeaderFont([$this->font, '', PDF_FONT_SIZE_MAIN]);
        $this->setFooterFont([$this->font, '', PDF_FONT_SIZE_MAIN]);
        $this->setFont($this->font, '', PDF_FONT_SIZE_MAIN);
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
