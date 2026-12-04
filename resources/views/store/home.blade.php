@extends('layouts.store')
@section('title', 'Shop D. Nakama | Mangas, figuras y anime en Chile')
@section('content')
<x-store.hero />
<x-store.categories :categories="$categories" />
<x-store.products :products="$products" :categories="$categories" />
<x-store.benefits />
@endsection
