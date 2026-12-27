{if !empty($bookurier_awb_is_legacy_ui)}
<div class="panel panel-default bookurier-awb-panel">
  <div class="panel-heading">
    <strong>{$bookurier_awb_title|escape:'html':'UTF-8'}</strong>
  </div>
  <div class="panel-body">
{else}
<div class="card mt-2 bookurier-awb-panel">
  <div class="card-header">
    <h3 class="card-header-title">{$bookurier_awb_title|escape:'html':'UTF-8'}</h3>
  </div>
  <div class="card-body">
{/if}
    {if !empty($bookurier_awb_code)}
      {if !empty($bookurier_awb_courier)}
        <p>
          <strong>{$bookurier_awb_courier_label|escape:'html':'UTF-8'}:</strong>
          {$bookurier_awb_courier|escape:'html':'UTF-8'}
        </p>
      {/if}
      <p>
        <strong>{$bookurier_awb_code_label|escape:'html':'UTF-8'}:</strong>
        {$bookurier_awb_code|escape:'html':'UTF-8'}
      </p>
      {if !empty($bookurier_awb_status)}
        <p>
          <strong>{$bookurier_awb_status_label|escape:'html':'UTF-8'}:</strong>
          {$bookurier_awb_status|escape:'html':'UTF-8'}
        </p>
      {/if}
    {else}
      <p>{$bookurier_awb_empty_label|escape:'html':'UTF-8'}</p>
      {if !empty($bookurier_awb_error)}
        <div class="alert alert-danger" role="alert">
          {$bookurier_awb_error|escape:'html':'UTF-8'}
        </div>
      {/if}
    {/if}
    {if !empty($bookurier_attempts)}
      <h4>{l s='Courier attempts' mod='bookurier'}</h4>
      <div class="table-responsive">
        <table class="table">
          <thead><tr>
            <th>{l s='Date' mod='bookurier'}</th>
            <th>{l s='Courier' mod='bookurier'}</th>
            <th>{l s='Result' mod='bookurier'}</th>
            <th>{l s='Details' mod='bookurier'}</th>
          </tr></thead>
          <tbody>
            {foreach $bookurier_attempts as $attempt}
              <tr>
                <td>{$attempt.created_at|escape:'html':'UTF-8'}</td>
                <td>{$attempt.courier_label|escape:'html':'UTF-8'}</td>
                <td>{$attempt.outcome_label|escape:'html':'UTF-8'}</td>
                <td>{$attempt.message|escape:'html':'UTF-8'} {$attempt.awb_code|escape:'html':'UTF-8'}</td>
              </tr>
            {/foreach}
          </tbody>
        </table>
      </div>
    {/if}
    {if !empty($bookurier_blocked_attempt)}
      <div class="alert alert-warning">
        {l s='Generation is blocked until this attempt is verified with the courier. Do not retry while the original request may still be processing.' mod='bookurier'}
      </div>
      <form method="post" action="{$bookurier_resolve_url|escape:'html':'UTF-8'}">
        <input type="hidden" name="token" value="{$bookurier_resolve_token|escape:'html':'UTF-8'}">
        <input type="hidden" name="bookurier_resolve_order" value="{$bookurier_awb_order_id|intval}">
        <input type="hidden" name="bookurier_resolve_attempt" value="{$bookurier_blocked_attempt.id_attempt|intval}">
        <p>
          <label><input type="radio" name="bookurier_resolution" value="existing" required>
            {l s='An AWB exists' mod='bookurier'}
          </label>
          <input type="text" name="bookurier_existing_awb" maxlength="64" value="{$bookurier_blocked_attempt.awb_code|escape:'html':'UTF-8'}" aria-label="{l s='Existing AWB number' mod='bookurier'}">
        </p>
        <p>
          <label><input type="radio" name="bookurier_resolution" value="absent" required>
            {l s='The courier confirmed that no AWB was created' mod='bookurier'}
          </label>
        </p>
        <p>
          <label><input type="checkbox" name="bookurier_verified" value="1" required>
            {l s='I verified the final result with the courier.' mod='bookurier'}
          </label>
        </p>
        <button type="submit" class="btn btn-default" name="submitBookurierResolve" value="1">
          {l s='Record verification' mod='bookurier'}
        </button>
      </form>
    {/if}
    {if !empty($bookurier_awb_download_url)}
      <p>
        <a class="btn btn-primary" href="{$bookurier_awb_download_url|escape:'html':'UTF-8'}" target="_blank" rel="noopener">
          {$bookurier_awb_download_label|escape:'html':'UTF-8'}
        </a>
      </p>
    {/if}
    {if !empty($bookurier_awb_generate_url)}
      <p>
        <button
          type="button"
          class="btn btn-default js-bookurier-generate-awb"
          data-url="{$bookurier_awb_generate_url|escape:'html':'UTF-8'}"
          data-order-id="{$bookurier_awb_order_id|intval}"
          data-loading-label="{$bookurier_awb_generating_label|escape:'html':'UTF-8'}"
        >
          {$bookurier_awb_generate_label|escape:'html':'UTF-8'}
        </button>
      </p>
      <script>
        (function () {
          var selector = '.js-bookurier-generate-awb[data-order-id="{$bookurier_awb_order_id|intval}"]';
          var button = document.querySelector(selector);
          if (!button || button.getAttribute('data-bound') === '1') {
            return;
          }

          button.setAttribute('data-bound', '1');
          button.addEventListener('click', function () {
            if (button.disabled) {
              return;
            }

            var originalLabel = button.textContent;
            button.disabled = true;
            button.textContent = button.getAttribute('data-loading-label') || originalLabel;

            fetch(button.getAttribute('data-url'), {
              method: 'GET',
              credentials: 'same-origin'
            })
              .then(function (response) {
                return response.json().catch(function () {
                  return { success: false, message: 'Invalid response.' };
                });
              })
              .then(function (payload) {
                if (payload && payload.success) {
                  window.location.reload();
                  return;
                }

                alert(payload && payload.message ? payload.message : 'Could not generate AWB.');
                window.location.reload();
              })
              .catch(function () {
                alert('Could not generate AWB.');
                window.location.reload();
              });
          });
        })();
      </script>
    {/if}
  </div>
</div>

{if !empty($bookurier_awb_is_legacy_ui)}
  <style>
    .bookurier-awb-panel {
      margin-top: 12px;
    }
    .bookurier-awb-panel .panel-body {
      padding: 14px !important;
    }
    .bookurier-awb-panel p {
      margin: 0 0 10px;
      overflow-wrap: anywhere;
      word-break: break-word;
    }
    .bookurier-awb-panel .btn {
      white-space: normal;
    }
  </style>
{/if}
