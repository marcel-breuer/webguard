@props(['url'])

<tr>
    <td
        class="header"
        bgcolor="#1d2036"
        style="background-color: #1d2036; border-radius: 14px 14px 0 0; padding: 24px 16px; text-align: center"
    >
        <a href="{{ $url }}" class="mail-brand-link" target="_blank" rel="noopener">
            <span class="mail-logo-mark" style="background-color: #7e22ce; color: #ffffff">WG</span>
            <span class="mail-brand-copy">
                <span class="mail-brand-name" style="color: #fbfaff">{{ __('app.name') }}</span>
                <span class="mail-brand-subtitle" style="color: #dcd9e8">{{ __('mail.general.brand_subtitle') }}</span>
            </span>
        </a>
    </td>
</tr>
