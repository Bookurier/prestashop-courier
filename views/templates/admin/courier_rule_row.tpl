<div class="bookurier-rule">
  <div class="bookurier-rule-field">
    <label class="control-label" for="bookurier-state-{$rule_index|escape:'html':'UTF-8'}">
      {l s='County' mod='bookurier'}
    </label>
    <div>
      <select
        id="bookurier-state-{$rule_index|escape:'html':'UTF-8'}"
        class="form-control"
        name="bookurier_rules[{$rule_index|escape:'html':'UTF-8'}][state]"
        required
        aria-label="{l s='County' mod='bookurier'}"
      >
        <option value="">{l s='Select county' mod='bookurier'}</option>
        {foreach $bookurier_counties as $county}
          <option
            value="{$county.id_state|intval}"
            {if $rule.state == $county.id_state}selected{/if}
          >
            {$county.name|escape:'html':'UTF-8'}
          </option>
        {/foreach}
      </select>
    </div>
  </div>
  <div class="bookurier-rule-field">
    <label class="control-label" for="bookurier-city-{$rule_index|escape:'html':'UTF-8'}">
      {l s='Locality (optional)' mod='bookurier'}
    </label>
    <div>
      <input
        id="bookurier-city-{$rule_index|escape:'html':'UTF-8'}"
        class="form-control"
        name="bookurier_rules[{$rule_index|escape:'html':'UTF-8'}][city]"
        value="{$rule.city|escape:'html':'UTF-8'}"
        maxlength="64"
        placeholder="{l s='All localities' mod='bookurier'}"
        aria-label="{l s='Locality (optional)' mod='bookurier'}"
      >
    </div>
  </div>
  <div class="bookurier-rule-field">
    <label class="control-label" for="bookurier-courier-{$rule_index|escape:'html':'UTF-8'}">
      {l s='Courier' mod='bookurier'}
    </label>
    <div>
      <select
        id="bookurier-courier-{$rule_index|escape:'html':'UTF-8'}"
        class="form-control"
        name="bookurier_rules[{$rule_index|escape:'html':'UTF-8'}][courier]"
        aria-label="{l s='Courier' mod='bookurier'}"
      >
        {foreach $bookurier_couriers as $code => $name}
          <option
            value="{$code|escape:'html':'UTF-8'}"
            {if $rule.courier == $code}selected{/if}
          >
            {$name|escape:'html':'UTF-8'}
          </option>
        {/foreach}
        <option disabled>Sameday — {l s='Not available yet' mod='bookurier'}</option>
        <option disabled>DPD — {l s='Not available yet' mod='bookurier'}</option>
        <option disabled>FAN Courier — {l s='Not available yet' mod='bookurier'}</option>
      </select>
    </div>
  </div>
  <div class="bookurier-rule-actions">
    <div>
      <button type="button" class="btn btn-default bookurier-remove-rule">
        {l s='Delete' mod='bookurier'}
      </button>
    </div>
  </div>
</div>
