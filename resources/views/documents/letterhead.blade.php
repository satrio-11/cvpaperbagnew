@php
    $lhCompany = $companyName ?? App\Support\Settings::get('company_name', 'CV Paperbag Abadi');
    $lhAddress = trim((string) ($companyAddress ?? App\Support\Settings::get('company_address', '')));
    $lhPhone = trim((string) ($companyPhone ?? App\Support\Settings::get('company_phone', '')));
    $lhLogo = $logoUri ?? App\Support\CompanyLogo::dataUri();
    $lhTitle = trim((string) ($docTitle ?? ''));
    $lhNumber = trim((string) ($docNumber ?? ''));
@endphp
<header class="head letterhead">
    <table class="letterhead-table" role="presentation">
        <tr>
            <td class="letterhead-logo-cell">
                <img class="document-logo" src="{{ $lhLogo }}" alt="Logo {{ $lhCompany }}">
            </td>
            <td class="letterhead-company-cell">
                <div class="company">{{ $lhCompany }}</div>
                @if($lhAddress !== '')
                    <div class="address">{{ $lhAddress }}</div>
                @endif
                @if($lhPhone !== '')
                    <div class="address">{{ $lhPhone }}</div>
                @endif
            </td>
            <td class="letterhead-doc-cell">
                @if($lhTitle !== '')
                    <div class="doc-type">{{ $lhTitle }}</div>
                @endif
                @if($lhNumber !== '')
                    <div class="doc-number">{{ $lhNumber }}</div>
                @endif
            </td>
        </tr>
    </table>
</header>
