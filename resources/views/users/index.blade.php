@extends('layouts.app')

@section('title', 'ユーザー管理')

@section('content')
  @can('create', App\Models\User::class)
    <div class="page-actions">
      <a href="{{ route('users.create') }}" class="btn btn--primary">+ 新規ユーザー登録</a>
    </div>
  @endcan

  @error('user')
    <p role="alert" class="alert alert--error">{{ $message }}</p>
  @enderror

  <table class="data-table">
    <thead>
      <tr>
        <th>氏名</th>
        <th>メールアドレス</th>
        <th>役割(複数可)</th>
        <th>状態</th>
        <th>操作</th>
      </tr>
    </thead>
    <tbody>
      @forelse ($users as $user)
        <tr>
          <td>{{ $user->name }}</td>
          <td>{{ $user->email }}</td>
          <td>{{ $user->roleLabels() }}</td>
          <td>{{ $user->is_active ? '有効' : '無効' }}</td>
          <td>
            <div class="data-table__actions">
              @can('update', $user)
                <a href="{{ route('users.edit', $user) }}" class="btn btn--secondary btn--small">編集</a>
              @endcan

              @if ($user->is_active)
                @can('deactivate', $user)
                  <form action="{{ route('users.deactivate', $user) }}" method="POST"
                    onsubmit="return confirm(@js("「{$user->name}」を無効化しますか？ログイン中の場合は即時にログアウトされます。"))">
                    @csrf
                    @method('PATCH')
                    <button type="submit" class="btn btn--secondary btn--small">無効化</button>
                  </form>
                @endcan
              @else
                @can('activate', $user)
                  <form action="{{ route('users.activate', $user) }}" method="POST"
                    onsubmit="return confirm(@js("「{$user->name}」を再有効化しますか？"))">
                    @csrf
                    @method('PATCH')
                    <button type="submit" class="btn btn--secondary btn--small">再有効化</button>
                  </form>
                @endcan
              @endif
            </div>
          </td>
        </tr>
      @empty
        <tr><td colspan="5">ユーザーがいません。</td></tr>
      @endforelse
    </tbody>
  </table>
@endsection
