
@props(['title'=>'Belum ada data','description'=>'Data yang sesuai akan tampil di sini.','icon'=>'clipboard'])
<div class="empty"><span class="empty-icon"><x-icon :name="$icon"/></span><h3>{{ $title }}</h3><p>{{ $description }}</p>{{ $slot }}</div>
