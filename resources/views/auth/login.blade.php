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
      <p class="site-header__title">採用管理システム</p>
    </div>
  </header>

  <main class="page page--narrow">
    <h1>採用管理システム ログイン</h1>

    @if ($errors->any())
      <div class="alert alert--error" role="alert">
        @foreach ($errors->all() as $error)
          <p>{{ $error }}</p>
        @endforeach
      </div>
    @endif

    <form action="{{ route('login') }}" method="post">
    @csrf

    <div>
      <label for="email">メールアドレス</label>
      <input type="email" name="email" id="email" value="{{ old('email') }}" placeholder="email@example.com" required autofocus>
    </div>

    <div>
      <label for="password">パスワード</label>
      <input type="password" name="password" id="password" required>
    </div>

    <button type="submit">ログイン</button>
  </form>
</body>
</html>
