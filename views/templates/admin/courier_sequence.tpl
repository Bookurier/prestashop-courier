<div class="bookurier-sequence" data-name="{$sequence_name|escape:'html':'UTF-8'}">
  <div class="bookurier-sequence-items">
    {foreach $sequence as $selected}
      <div class="bookurier-sequence-item">
        <span class="bookurier-sequence-position"></span>
        <select class="form-control" name="{$sequence_name|escape:'html':'UTF-8'}[]" aria-label="{l s='Courier' mod='bookurier'}">
          {foreach $bookurier_couriers as $code => $name}
            <option value="{$code|escape:'html':'UTF-8'}" {if $selected == $code}selected{/if}>
              {$name|escape:'html':'UTF-8'}
            </option>
          {/foreach}
        </select>
        <button type="button" class="btn btn-default bookurier-courier-up" aria-label="{l s='Move up' mod='bookurier'}">↑</button>
        <button type="button" class="btn btn-default bookurier-courier-down" aria-label="{l s='Move down' mod='bookurier'}">↓</button>
        <button type="button" class="btn btn-default bookurier-courier-remove">{l s='Remove' mod='bookurier'}</button>
      </div>
    {/foreach}
  </div>
  <button type="button" class="btn btn-default bookurier-courier-add">{l s='Add backup courier' mod='bookurier'}</button>
</div>
