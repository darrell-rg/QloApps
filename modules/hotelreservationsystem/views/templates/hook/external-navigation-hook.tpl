{*
* NOTICE OF LICENSE
*
* This source file is subject to the Open Software License version 3.0
* that is bundled with this package in the file LICENSE.md
* It is also available through the world-wide-web at this URL:
* https://opensource.org/license/osl-3-0-php
* If you did not receive a copy of the license and are unable to
* obtain it through the world-wide-web, please send an email
* to support@qloapps.com so we can send you a copy immediately.
*
* DISCLAIMER
*
* Do not edit or add to this file if you wish to upgrade this module to a newer
* versions in the future. If you wish to customize this module for your needs
* please refer to https://store.webkul.com/customisation-guidelines for more information.
*
* @author Webkul IN
* @copyright Since 2010 Webkul
* @license https://opensource.org/license/osl-3-0-php Open Software License version 3.0
*}

{if ($email != '') || ($phone != '') || ($address != '')}
    <ul class="nav nav-pills nav-stacked wk-nav-style wk-nav-contact">
        {if $address != ''}
            <li>
                <span class="wk-nav-address">
                    <i class="icon-map-marker"></i>
                    {$address|escape:'html':'UTF-8'}
                </span>
            </li>
        {/if}
        {if $phone != ''}
            <li>
                <a href="tel:{$phone|replace:' ':''|escape:'html':'UTF-8'}">
                    <i class="icon-phone"></i>
                    {$phone|escape:'html':'UTF-8'}
                </a>
            </li>
        {/if}
        {if $email != ''}
            <li>
                <a href="mailto:{$email|escape:'html':'UTF-8'}">
                    <i class="icon-envelope-o"></i>
                    {$email|escape:'html':'UTF-8'}
                </a>
            </li>
        {/if}
    </ul>
{/if}
