<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dokumentasi API - {{ appProfile()->app_name ?: 'Kecamatan SAE' }} ({{ $region }})</title>
    <style>
        body {
            margin: 0;
            padding: 0;
        }
    </style>
</head>
<body>
    <script
        id="api-reference"
        data-url="{{ $specUrl }}"
        data-configuration='{"theme":"default","layout":"modern","defaultHttpClient":{"targetKey":"shell","clientKey":"curl"}}'>
    </script>
    <script src="https://cdn.jsdelivr.net/npm/@scalar/api-reference"></script>
</body>
</html>
