<div class="panel" id="bookurier-rules">
  <h3>
    {l s='Courier rules' mod='bookurier'}
  </h3>
  <p>
    {l s='Rules use the delivery address. A locality rule takes priority over a county rule. Without a matching rule, the default courier is used. Sameday Locker is separate.' mod='bookurier'}
  </p>
  <p>
    {l s='Only couriers with address delivery implemented can be selected.' mod='bookurier'}
  </p>
  <form class="form-horizontal" method="post" action="{$bookurier_rules_action|escape:'html':'UTF-8'}">
    <input type="hidden" name="token" value="{$bookurier_rules_token|escape:'html':'UTF-8'}">
    <div class="bookurier-default-courier">
      <label class="control-label" for="bookurier-default-courier">
        {l s='Default courier' mod='bookurier'}
      </label>
      <select class="form-control" id="bookurier-default-courier" name="bookurier_default_courier">
        {foreach $bookurier_couriers as $code => $name}
          <option
            value="{$code|escape:'html':'UTF-8'}"
            {if $bookurier_default_courier == $code}selected{/if}
          >
            {$name|escape:'html':'UTF-8'}
          </option>
        {/foreach}
      </select>
      <p class="help-block">
        {l s='Used when no locality or county rule matches.' mod='bookurier'}
      </p>
    </div>
    <div class="bookurier-rule-list">
      {foreach $bookurier_rules as $rule_index => $rule}
        {include file='./courier_rule_row.tpl' rule=$rule rule_index=$rule_index}
      {/foreach}
    </div>
    <div class="panel-footer">
      <button type="button" class="btn btn-default" id="bookurier-add-rule">
        {l s='Add rule' mod='bookurier'}
      </button>
      <button type="submit" class="btn btn-primary pull-right" name="submitBookurierRules" value="1">
        {l s='Save rules' mod='bookurier'}
      </button>
    </div>
  </form>
  <template id="bookurier-rule-template">
    {include file='./courier_rule_row.tpl' rule=['state'=>0,'city'=>'','courier'=>'bookurier'] rule_index='__INDEX__'}
  </template>
</div>

<style>
#bookurier-rules .bookurier-default-courier {
  max-width: 900px;
  margin: 16px auto;
}

#bookurier-rules .bookurier-default-courier select {
  max-width: 440px;
}

#bookurier-rules .bookurier-default-courier label {
  display: block;
  text-align: left;
  margin-bottom: 5px;
}

#bookurier-rules .bookurier-rule-list {
  max-width: 900px;
  margin: 0 auto;
}

#bookurier-rules .bookurier-rule {
  display: grid;
  grid-template-columns: 1fr 1fr;
  gap: 10px 20px;
  padding: 16px 0;
}

#bookurier-rules .bookurier-rule + .bookurier-rule {
  border-top: 1px solid #8885;
}

#bookurier-rules .bookurier-rule .control-label {
  display: block;
  float: none;
  text-align: left;
  padding: 0;
  margin-bottom: 5px;
}

#bookurier-rules .bookurier-rule-actions {
  align-self: end;
  justify-self: end;
}

#bookurier-rules .bookurier-rule-field {
  min-width: 0;
}

@media (max-width: 600px) {
  #bookurier-rules .bookurier-rule {
    grid-template-columns: 1fr;
  }
}
</style>
<script>
(function () {
  var root = document.getElementById('bookurier-rules');
  var body = root.querySelector('.bookurier-rule-list');
  var next = {$bookurier_rules|count};
  document.getElementById('bookurier-add-rule').addEventListener('click', function () {
    body.insertAdjacentHTML(
      'beforeend',
      document.getElementById('bookurier-rule-template').innerHTML.replace(/__INDEX__/g, next++)
    );
  });
  root.addEventListener('click', function (event) {
    if (event.target.classList.contains('bookurier-remove-rule')) {
      var row = event.target.closest('.bookurier-rule');
      row.parentNode.removeChild(row);
    }
  });
})();
</script>
