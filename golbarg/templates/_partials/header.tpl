{**
 * Two parts: a slim strip with the shop's contact details, and the main row with
 * logo, search, account and cart. The menu sits under them on wide screens (see custom.css).
 * Based on Hummingbird; same hooks, but each module is placed on its own.
 *}

{$headerBanner = 'header-banner'}
{$headerTop = 'header-top'}
{$headerBottom = 'header-bottom'}
{$headerNavFullWidth = 'header-nav-full-width'}

{capture name="header_banner"}{hook h='displayBanner'}{/capture}
{block name='header_banner'}
  {if !empty($smarty.capture.header_banner)}
    <div class="{$headerBanner}">
      {$smarty.capture.header_banner nofilter}
    </div>
  {/if}
{/block}

{block name='header_nav'}
  <div class="{$headerTop} d-none d-md-block">
    <div class="container-md {$headerTop}__row">
      <div class="{$headerTop}__left">
        {hook h='displayNav1'}
      </div>
      <div class="{$headerTop}__right">
        {* Language, currency and anything else that is added here. *}
        {hook h='displayNav2' excl='ps_customersignin,ps_shoppingcart'}
      </div>
    </div>
  </div>
{/block}

{block name='header_bottom'}
  <div class="{$headerBottom}">
    <div class="{$headerBottom}__container container-md">
      <div class="{$headerBottom}__row row gx-2 gx-md-4 align-items-center">
        <div class="{$headerBottom}__logo d-flex align-items-center col-auto me-auto me-md-0">
          {if $shop.logo_details}
            {if $page.page_name == 'index'}<h1 class="{$headerBottom}__h1 mb-0">{/if}
              {renderLogo}
            {if $page.page_name == 'index'}</h1>{/if}
          {/if}
        </div>

        {hook h='displayTop'}

        <div class="{$headerBottom}__actions d-none d-md-flex col-auto order-3">
          {hook h='displayNav2' mod='ps_customersignin'}
          {hook h='displayNav2' mod='ps_shoppingcart'}
        </div>

        {* On phones the theme's script moves the two blocks above into these. *}
        <div id="_mobile_ps_customersignin" class="d-md-none d-flex col-auto">
          <div class="header-block">
            <a href="{$urls.pages.my_account}" class="header-block__action-btn" aria-label="{l s='Your account' d='Shop.Theme.Customeraccount'}">
              <i class="material-icons header-block__icon" aria-hidden="true">&#xE853;</i>
            </a>
          </div>
        </div>

        {if !$configuration.is_catalog}
          <div id="_mobile_ps_shoppingcart" class="d-md-none d-flex col-auto">
            <div class="header-block">
              <a href="{$urls.pages.cart}" class="header-block__action-btn" aria-label="{l s='Cart' d='Shop.Theme.Checkout'}">
                <i class="material-icons header-block__icon" aria-hidden="true">&#xE8CC;</i>
                <span class="header-block__badge">{$cart.products_count}</span>
              </a>
            </div>
          </div>
        {/if}
      </div>
    </div>
  </div>

  {capture name="nav_full_width"}{hook h='displayNavFullWidth'}{/capture}
  {if !empty($smarty.capture.nav_full_width)}
    <div class="{$headerNavFullWidth}">
      {$smarty.capture.nav_full_width nofilter}
    </div>
  {/if}
{/block}
