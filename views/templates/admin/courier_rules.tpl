<div class="panel" id="bookurier-rules">
  <h3>
    {l s='Courier rules' mod='bookurier'}
  </h3>
  <div class="bookurier-rules-intro">
    <p>
      {l s='Rules use the delivery address. A locality rule takes priority over a county rule. Without a matching rule, the default courier list is used. Sameday Locker is separate.' mod='bookurier'}
    </p>
    <p>
      {l s='Couriers are tried in order, only after an eligible refusal. Invalid data stops generation; an uncertain result requires verification.' mod='bookurier'}
    </p>
  </div>
  <form class="form-horizontal" method="post" action="{$bookurier_rules_action|escape:'html':'UTF-8'}">
    <input type="hidden" name="token" value="{$bookurier_rules_token|escape:'html':'UTF-8'}">
    <div class="bookurier-default-courier">
      <label class="control-label">
        {l s='Default courier' mod='bookurier'}
      </label>
      {include file='./courier_sequence.tpl' sequence=$bookurier_default_courier sequence_name='bookurier_default_couriers'}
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
    {include file='./courier_rule_row.tpl' rule=['state'=>0,'city'=>'','courier'=>'bookurier','couriers'=>['bookurier']] rule_index='__INDEX__'}
  </template>
</div>

<style>
#bookurier-rules .bookurier-sequence-item {
  display: flex;
  align-items: center;
  gap: 6px;
  margin-bottom: 6px;
}
#bookurier-rules .bookurier-sequence-item select { flex: 1; min-width: 90px; }
#bookurier-rules .bookurier-sequence { grid-column: 1 / -1; }

#bookurier-rules .bookurier-rules-intro,
#bookurier-rules .bookurier-default-courier,
#bookurier-rules .bookurier-rule-list {
  max-width: 900px;
  margin: 0 auto;
}

#bookurier-rules .bookurier-default-courier {
  padding: 16px 0;
}

#bookurier-rules .bookurier-default-courier label {
  display: block;
  text-align: left;
  margin-bottom: 5px;
}

#bookurier-rules .bookurier-rule-list {
  counter-reset: bookurier-rule;
}

#bookurier-rules .bookurier-rule {
  display: grid;
  grid-template-columns: 1fr 1fr;
  gap: 10px 20px;
  padding: 16px;
  margin-bottom: 16px;
  border: 1px solid #a0a0a0;
  border-radius: 4px;
  counter-increment: bookurier-rule;
}

#bookurier-rules .bookurier-rule-header {
  grid-column: 1 / -1;
  display: flex;
  align-items: center;
  justify-content: space-between;
  padding-bottom: 10px;
  border-bottom: 1px solid #a0a0a0;
}

#bookurier-rules .bookurier-rule-number:after {
  content: counter(bookurier-rule);
}

#bookurier-rules .bookurier-rule .control-label {
  display: block;
  float: none;
  text-align: left;
  padding: 0;
  margin-bottom: 5px;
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
  function refresh(sequence) {
    var rows = sequence.querySelectorAll('.bookurier-sequence-item');
    var selected = Array.prototype.map.call(rows, function (row) { return row.querySelector('select').value; });
    Array.prototype.forEach.call(rows, function (row, index) {
      row.querySelector('.bookurier-sequence-position').textContent = (index + 1) + '.';
      row.querySelector('.bookurier-courier-up').disabled = index === 0;
      row.querySelector('.bookurier-courier-down').disabled = index === rows.length - 1;
      row.querySelector('.bookurier-courier-remove').disabled = rows.length === 1;
      var select = row.querySelector('select');
      Array.prototype.forEach.call(select.options, function (option) {
        option.disabled = option.value !== select.value && selected.indexOf(option.value) !== -1;
      });
    });
    sequence.querySelector('.bookurier-courier-add').disabled = rows.length >= rows[0].querySelector('select').options.length;
  }
  function refreshAll() {
    Array.prototype.forEach.call(root.querySelectorAll('.bookurier-sequence'), refresh);
  }
  refreshAll();
  root.addEventListener('change', refreshAll);
  root.addEventListener('click', function (event) {
    var button = event.target;
    var sequence = button.closest('.bookurier-sequence');
    if (sequence) {
      var items = sequence.querySelector('.bookurier-sequence-items');
      var row = button.closest('.bookurier-sequence-item');
      if (button.classList.contains('bookurier-courier-add')) {
        var clone = items.firstElementChild.cloneNode(true);
        var used = Array.prototype.map.call(items.querySelectorAll('select'), function (select) { return select.value; });
        var free = Array.prototype.filter.call(clone.querySelector('select').options, function (option) { return used.indexOf(option.value) === -1; });
        if (free.length) {
          clone.querySelector('select').value = free[0].value;
          items.appendChild(clone);
        }
      } else if (button.classList.contains('bookurier-courier-up') && row.previousElementSibling) {
        items.insertBefore(row, row.previousElementSibling);
      } else if (button.classList.contains('bookurier-courier-down') && row.nextElementSibling) {
        items.insertBefore(row.nextElementSibling, row);
      } else if (button.classList.contains('bookurier-courier-remove') && items.children.length > 1) {
        items.removeChild(row);
      }
      refresh(sequence);
    }
    refreshAll();
    if (event.target.classList.contains('bookurier-remove-rule')) {
      var row = event.target.closest('.bookurier-rule');
      row.parentNode.removeChild(row);
    }
  });
})();
</script>
