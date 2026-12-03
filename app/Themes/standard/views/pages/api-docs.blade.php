<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>{{ $title }} — Reference</title>
  <link rel="stylesheet" href="@asset('assets/js/libs/swagger-ui/swagger-ui.css')">
  <style>body{margin:0;background:#fafafa}</style>
</head>
<body>
  <div id="swagger-ui"></div>
  <script src="@asset('assets/js/libs/swagger-ui/swagger-ui-bundle.js')" @nonce></script>
  <script @nonce>
    window.addEventListener('load', function () {
      window.ui = SwaggerUIBundle({
        url: {!! $specUrlJs !!},
        dom_id: '#swagger-ui',
        deepLinking: true,
        persistAuthorization: true,
      });
    });
  </script>
</body>
</html>
