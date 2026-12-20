<?php
/**
 * Copyright (C) 2026 thirty bees
 *
 * @author    thirty bees <modules@thirtybees.com>
 * @copyright 2026 thirty bees
 * @license   https://opensource.org/licenses/afl-3.0.php  Academic Free License (AFL 3.0)
 */

if (!defined('_TB_VERSION_')) {
    exit;
}

/**
 * Legal texts as PDF files. Existing shops keep the text in the mail until they switch the option on.
 *
 * @param Advancedeucompliance $module
 *
 * @return bool
 * @throws PrestaShopException
 */
function upgrade_module_3_3_0($module)
{
    return (bool) $module->registerHook('actionEmailSendBefore');
}
