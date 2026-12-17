@php
    $archivoApariencia = public_path('css/apariencia.css');
    $versionApariencia = is_file($archivoApariencia) ? filemtime($archivoApariencia) : 1;
@endphp
<link rel="stylesheet" href="{{ asset('css/apariencia.css') }}?v={{ $versionApariencia }}">
