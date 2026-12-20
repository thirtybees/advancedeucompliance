{**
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
 *}

<div class="panel">
    <div class="panel-heading">
        <i class="icon-book"></i>
        {l s='Manual' mod='advancedeucompliance'}
    </div>
    <h4>{l s='What this module does' mod='advancedeucompliance'}</h4>
    <p>{l s='It links your legal CMS pages to the checkout and to the emails of your shop, and it shows legal labels next to your prices.' mod='advancedeucompliance'}</p>
    <h4>{l s='Send the terms with the order confirmation' mod='advancedeucompliance'}</h4>
    <ol>
        <li>{l s='Create a CMS page for each legal text under Preferences > CMS and fill it in for every language and shop.' mod='advancedeucompliance'}</li>
        <li>{l s='Choose that page under "%s" and save.' sprintf=[$label_pages] mod='advancedeucompliance'}</li>
        <li>{l s='Tick the texts you want to send at "Order conf" under "%s" and save.' sprintf=[$label_mails] mod='advancedeucompliance'}</li>
        <li>{l s='Switch on "%1$s" under "%2$s".' sprintf=[$label_pdf, $label_features] mod='advancedeucompliance'}</li>
        <li>{l s='Place a test order and check the email.' mod='advancedeucompliance'}</li>
    </ol>
    <h4>{l s='Which email to choose' mod='advancedeucompliance'}</h4>
    <p>{l s='Use the order confirmation. The invoice email can come later, or not at all. The customer must also be able to read and save the terms before ordering, so keep the terms checkbox in the checkout switched on.' mod='advancedeucompliance'}</p>
    <p>{l s='For consumers, also link the revocation terms and the revocation form.' mod='advancedeucompliance'}</p>
    <h4>{l s='How the PDF is made' mod='advancedeucompliance'}</h4>
    <ul>
        <li>{l s='Each linked page becomes one PDF file, next to the invoice if there is one.' mod='advancedeucompliance'}</li>
        <li>{l s='With "%s" enabled, all pages are put in one file. It is named after the first page, usually the terms.' sprintf=[$label_combined] mod='advancedeucompliance'}</li>
        <li>{l s='The PDF is made from the CMS page when the email is sent, so a change applies to the next order.' mod='advancedeucompliance'}</li>
        <li>{l s='Images in the page are left out of the PDF. Text, lists and tables are kept.' mod='advancedeucompliance'}</li>
        <li>{l s='If a PDF cannot be made, the text is added at the bottom of the email and a warning is logged.' mod='advancedeucompliance'}</li>
    </ul>
    <h4>{l s='Languages' mod='advancedeucompliance'}</h4>
    <p>{l s='The customer gets the text in the language of the email. If the page is empty in that language, the default language of the shop is used. If that is empty too, the email is sent without the text and a warning is logged.' mod='advancedeucompliance'}</p>
    <h4>{l s='Multistore' mod='advancedeucompliance'}</h4>
    <ul>
        <li>{l s='Open this page for "All shops" to choose the pages for every shop.' mod='advancedeucompliance'}</li>
        <li>{l s='Open it for one shop or shop group to choose a different page there.' mod='advancedeucompliance'}</li>
        <li>{l s='The text, logo and language always come from the shop of the order.' mod='advancedeucompliance'}</li>
        <li>{l s='The PDF options can be set per shop. The links between texts and emails are the same for all shops.' mod='advancedeucompliance'}</li>
    </ul>
    <h4>{l s='Good to know' mod='advancedeucompliance'}</h4>
    <p>{l s='This module helps you to send the right texts. It does not check whether your texts are legally correct.' mod='advancedeucompliance'}</p>
</div>
