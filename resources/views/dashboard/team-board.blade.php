<section class="panel">
    <div class="panel-header">
        <h2>{{ $role === 'warehouse' ? 'Pantauan Petugas Gudang' : 'Pantauan Operator Produksi' }}</h2>
        <span class="count-pill">{{ $team->count() }} orang</span>
    </div>
    <div class="team-board">
        @forelse($team as $member)
            <{{ $member['href'] ? 'a' : 'div' }} class="team-member is-{{ $member['tone'] }}" @if($member['href']) href="{{ $member['href'] }}" @endif>
                <span class="avatar" aria-hidden="true">{{ mb_substr($member['name'], 0, 1) }}</span>
                <span class="team-member-body">
                    <strong>{{ $member['name'] }}</strong>
                    <span>{{ $member['detail'] }}</span>
                    <small>{{ $member['counts'] }}</small>
                </span>
                <x-badge :value="$member['status']" :tone="$member['tone']"/>
            </{{ $member['href'] ? 'a' : 'div' }}>
        @empty
            <x-empty title="Belum ada anggota tim" description="Akun pelaksana yang aktif tampil di sini." icon="users"/>
        @endforelse
    </div>
</section>
