<ul class="nav nav-pills float-start" id="myTab" role="tablist">
    <li class="nav-item" role="presentation">
        <a class="nav-link {{ $nm_gudang == 'bk' ? 'active' : '' }}"
            href="{{ route('gudangBk.index', ['nm_gudang' => 'bk']) }}" type="button" role="tab"
            aria-controls="pills-home" aria-selected="true">Gudang Bk</a>
    </li>
    <li class="nav-item" role="presentation">
        <a class="nav-link {{ $nm_gudang == 'produksi' ? 'active' : '' }}"
            href="{{ route('gudangBk.index', ['nm_gudang' => 'produksi']) }}" type="button" role="tab"
            aria-controls="pills-home" aria-selected="true">Gudang Produksi</a>
    </li>
    <li class="nav-item" role="presentation">
        <a class="nav-link {{ $nm_gudang == 'reject' ? 'active' : '' }}"
            href="{{ route('gudangBk.index', ['nm_gudang' => 'reject']) }}" type="button" role="tab"
            aria-controls="pills-home" aria-selected="true">Gudang Reject</a>
    </li>
    <li class="nav-item" role="presentation">
        <a class="nav-link {{ $nm_gudang == 'campur' ? 'active' : '' }}"
            href="{{ route('gudangBk.campur') }}" type="button" role="tab"
            aria-controls="pills-home" aria-selected="true">Gudang Campur</a>
    </li>
    <li class="nav-item" role="presentation">
        <a class="nav-link {{ request()->routeIs('halawal.susut') && request()->query('nm_gudang') == 'susut' ? 'active' : '' }}"
            href="{{ route('halawal.susut', ['nm_gudang' => 'susut']) }}" type="button" role="tab"
            aria-controls="pills-home" aria-selected="true">Susut</a>
    </li>

</ul>
