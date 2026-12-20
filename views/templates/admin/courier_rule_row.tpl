<div class="bookurier-rule">
  <div class="bookurier-rule-header">
    <strong>{l s='Rule' mod='bookurier'} <span class="bookurier-rule-number"></span></strong>
    <button type="button" class="btn btn-default bookurier-remove-rule">
      {l s='Delete rule' mod='bookurier'}
    </button>
  </div>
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
  <div class="bookurier-rule-field" style="grid-column: 1 / -1;">
    <label class="control-label">{l s='Couriers in order' mod='bookurier'}</label>
    {capture assign=sequence_name}bookurier_rules[{$rule_index}][couriers]{/capture}
    {include file='./courier_sequence.tpl' sequence=$rule.couriers sequence_name=$sequence_name}
  </div>
</div>
