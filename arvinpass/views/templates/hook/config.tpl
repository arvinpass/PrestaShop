<div class="panel">
  <h3>ArvinPass Settings</h3>
  <form method="post">
    <div class="form-group">
      <label>API Key</label>
      <input type="text" name="ARVINPASS_API_KEY"
             value="{$arvinpass_api_key|escape:'htmlall':'UTF-8'}"
             class="form-control">
    </div>
    <div class="form-group">
      <label>Webhook Secret</label>
      <input type="text" name="ARVINPASS_WEBHOOK_SECRET"
             value="{$arvinpass_webhook_secret|escape:'htmlall':'UTF-8'}"
             class="form-control">
    </div>
    <div class="form-group">
      <label>
        <input type="checkbox" name="ARVINPASS_DEBUG" value="1"
               {if $arvinpass_debug}checked="checked"{/if}>
        Enable debug log
      </label>
    </div>
    <div class="form-group">
      <label>Webhook URL</label>
      <input type="text" readonly
             value="{$webhook_url|escape:'htmlall':'UTF-8'}"
             class="form-control">
    </div>
    <button type="submit" name="submitArvinpass" class="btn btn-primary">
      Save settings
    </button>
  </form>
</div>
