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
        <p class="site-header__system-name">採用管理システム</p>
        <h1 class="site-header__title">@yield('title', '採用管理システム')</h1>
      </div>
      <div class="site-header__user">
        <span>ログイン中: {{ auth()->user()->name }}</span>
        <form action="{{ route('logout') }}" method="post">
          @csrf
          <button type="submit" class="site-header__logout">ログアウト</button>
        </form>
      </div>
    </div>

    <nav class="global-nav">
      @if (auth()->user()->hasAnyRole([App\Enums\UserRole::Recruiter, App\Enums\UserRole::Admin]))
        <a href="{{ route('job-postings.index') }}" class="global-nav__link"
           aria-current="{{ request()->routeIs('job-postings.*') ? 'page' : 'false' }}">求人票一覧</a>
      @endif
      <a href="{{ route('candidacies.index') }}" class="global-nav__link"
         aria-current="{{ request()->routeIs('candidacies.*') ? 'page' : 'false' }}">応募者一覧</a>
      @if (auth()->user()->hasRole(App\Enums\UserRole::Admin))
        <a href="{{ route('users.index') }}" class="global-nav__link"
           aria-current="{{ request()->routeIs('users.*') ? 'page' : 'false' }}">ユーザー管理</a>
      @endif
    </nav>
  </header>

  <main class="page">
    @include('partials.demo-notice')
    {{-- フラッシュメッセージ(登録・更新の成功通知) --}}
    @if (session('status'))
      <p role="status" class="alert alert--success">{{ session('status') }}</p>
    @endif

    @yield('content')
  </main>
</body>
</html>
