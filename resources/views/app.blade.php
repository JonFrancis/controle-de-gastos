<!DOCTYPE html>
<html lang="pt-BR">
    <head>
        <meta charset="utf-8" />
        <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover" />
        <meta name="theme-color" content="#151a15" />
        <meta name="csrf-token" content="{{ csrf_token() }}" />
        <title inertia>Controle de Gastos</title>
        @viteReactRefresh
        @vite(['resources/css/app.css', 'resources/js/app.tsx'])
        @inertiaHead
    </head>
    <body class="bg-slate-950 text-slate-100 antialiased">
        @inertia
    </body>
</html>
