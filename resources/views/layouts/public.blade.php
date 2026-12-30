<!DOCTYPE html>
<html lang="ja">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>@yield('title', '採用管理システム')</title>
  @vite('resources/css/app.css')
</head>
<body>
  <header class="site-header">
    <div class="site-header__bar">
      <div>
        <p class="site-header__system-name">
          <a href="{{ route('public.jobs.index') }}" class="site-header__home-link">採用情報トップ</a>
        </p>
        <h1 class="site-header__title">@yield('title', '採用情報')</h1>
      </div>
    </div>
  </header>

  <main class="page">
    @include('partials.demo-notice')
    @yield('content')
  </main>
</body>
</html>
