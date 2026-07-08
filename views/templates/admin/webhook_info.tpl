<div class="panel">
    <div class="panel-heading">
        <i class="icon-link"></i> {$digitalpaye_webhook_title|escape:'html':'UTF-8'}
    </div>
    <div class="form-wrapper" style="padding:20px;">
        <div class="form-group">
            <div style="display:flex;gap:8px;max-width:560px;">
                <input type="text" id="digitalpaye_webhook_url_field"
                       readonly="readonly" aria-readonly="true"
                       value="{$digitalpaye_webhook_url|escape:'html':'UTF-8'}"
                       class="form-control"
                       style="flex:1;min-width:0;font-family:monospace;background:#f0f0f1;color:#50575e;cursor:default;" />
                <button type="button" id="digitalpaye_copy_btn" class="btn btn-default"
                        style="display:inline-flex;align-items:center;gap:6px;white-space:nowrap;">
                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="flex-shrink:0;">
                        <rect x="9" y="9" width="13" height="13" rx="2"></rect>
                        <path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"></path>
                    </svg>
                    <span id="digitalpaye_copy_label">{l s='Copy' mod='digitalpaye'}</span>
                </button>
            </div>
            <p class="help-block">{$digitalpaye_webhook_help|escape:'html':'UTF-8'}</p>
        </div>
    </div>
</div>
<script>
(function () {
    var btn = document.getElementById('digitalpaye_copy_btn');
    if (!btn) return;

    btn.addEventListener('click', function () {
        var input = document.getElementById('digitalpaye_webhook_url_field');
        var label = document.getElementById('digitalpaye_copy_label');
        if (!input || !label) return;

        var originalLabel = label.textContent;

        var fallbackCopy = function () {
            input.select();
            input.setSelectionRange(0, 99999);
            try { document.execCommand('copy'); } catch (err) { /* noop */ }
        };

        if (navigator.clipboard && navigator.clipboard.writeText) {
            navigator.clipboard.writeText(input.value).catch(fallbackCopy);
        } else {
            fallbackCopy();
        }

        label.textContent = '{l s='Copied!' mod='digitalpaye'}';
        setTimeout(function () { label.textContent = originalLabel; }, 1500);
    });
})();
</script>
