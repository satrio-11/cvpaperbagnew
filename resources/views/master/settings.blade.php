@extends('layouts.app')
@section('title','Pengaturan sistem')
@section('content')
<div class="page-heading"><div><h1>Pengaturan sistem</h1><p>Kelola identitas yang digunakan pada dokumen operasional.</p></div></div>
<form class="form-panel section-gap" method="post" action="{{ route('settings.save') }}">
    @csrf
    <x-field label="Nama perusahaan" name="company_name" :value="$settings['company_name'] ?? 'CV Paperbag Abadi'" :required="true"/>
    <x-field label="Alamat perusahaan" name="company_address" type="textarea" :value="$settings['company_address'] ?? ''" :required="true"/>
    <button class="btn btn-primary">Simpan identitas</button>
</form>
@endsection
