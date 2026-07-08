<div class="digitalpaye-payment-block" style="padding:15px;border:1px solid #ddd;border-radius:6px;margin-bottom:10px;">
    <p style="margin:0 0 10px;color:#555;">{$digitalpaye_description|escape:'html':'UTF-8'}</p>

    {if $digitalpaye_is_sandbox}
    <div style="background:#fffbeb;border:1px solid #fde68a;border-radius:6px;padding:8px 12px;margin-bottom:10px;font-size:12px;color:#92400e;">
        <strong>⚠️ {$digitalpaye_test_label|escape:'html':'UTF-8'}</strong> — {$digitalpaye_test_notice|escape:'html':'UTF-8'}
    </div>
    {/if}

    <a href="{$digitalpaye_action_url|escape:'html':'UTF-8'}" class="btn btn-primary">
        {$digitalpaye_title|escape:'html':'UTF-8'}
    </a>
</div>
