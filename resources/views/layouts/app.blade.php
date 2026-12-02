<!DOCTYPE html>
<html lang="ja">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>@yield('title', '採用管理システム')</title>
  @vite('resources/css/app.css')
</head>
<body>
  <header>
        <nav>
      @if (auth()->user()->hasAnyRole([App\Enums\UserRole::Recruiter, App\Enums\UserRole::Admin]))
        <a href="{{ route('job-postings.index') }}">求人票一覧</a>
      @endif
      <a href="{{ route('candidacies.index') }}">応募者一覧</a>
      @if (auth()->user()->hasRole(App\Enums\UserRole::Admin))
        <a href="{{ route('users.index') }}">ユーザー管理</a>
      @endif
    </nav>
    <div>
      <span>ログイン中: {{ auth()->user()->name }}</span>
      <form action="{{ route('logout') }}" method="post" style="display:inline">
        @csrf
        <button type="submit">ログアウト</button>
      </form>
    </div>
  </header>

  <hr>

  {{-- フラッシュメッセージ(登録・更新の成功通知) --}}
  @if (session('status'))
    <p role="status">{{ session('status') }}</p>
  @endif

  <main>
    @yield('content')
  </main>
</body>
</html>
