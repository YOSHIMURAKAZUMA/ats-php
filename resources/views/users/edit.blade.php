@extends('layouts.app')

@section('title', 'ユーザー編集')

@section('content')
  @php
    // エラーで戻ったときは送信した内容、初めて開いたときは現在の役割をチェック済みにする
    $checkedRoles = $errors->any()
        ? old('roles', [])
        : $user->roles->map(fn ($userRole) => $userRole->role->value)->all();
  @endphp

  <form action="{{ route('users.update', $user) }}" method="POST" class="form">
    @csrf
    @method('PUT')

    <div class="form__group">
      <label for="name" class="form__label">氏名</label>
      <input type="text" name="name" id="name" value="{{ old('name', $user->name) }}" class="form__input">
      @error('name')
        <p role="alert" class="form__error">{{ $message }}</p>
      @enderror
    </div>

    <div class="form__group">
      <label for="email" class="form__label">メールアドレス</label>
      <input type="email" name="email" id="email" value="{{ old('email', $user->email) }}" class="form__input">
      @error('email')
        <p role="alert" class="form__error">{{ $message }}</p>
      @enderror
    </div>

    <fieldset class="form__fieldset">
      <legend class="form__label">役割(1つ以上選択)</legend>
      @foreach (App\Enums\UserRole::cases() as $role)
        <label class="form__check">
          <input type="checkbox" name="roles[]" value="{{ $role->value }}"
            @checked(in_array($role->value, $checkedRoles))>
          {{ $role->label() }}
        </label>
      @endforeach
      @error('roles')
        <p role="alert" class="form__error">{{ $message }}</p>
      @enderror
      @error('roles.*')
        <p role="alert" class="form__error">{{ $message }}</p>
      @enderror
    </fieldset>

    <div class="form__group">
      <label for="password" class="form__label">パスワード</label>
      <input type="password" name="password" id="password" class="form__input">
      <p class="form__help">※変更する場合のみ入力して下さい(空欄なら変更しません)。10文字以上で、英大文字・英小文字・数字をそれぞれ1文字以上含めて下さい</p>
      @error('password')
        <p role="alert" class="form__error">{{ $message }}</p>
      @enderror
    </div>

    <div class="form__group">
      <label for="password_confirmation" class="form__label">パスワード(確認)</label>
      <input type="password" name="password_confirmation" id="password_confirmation" class="form__input">
    </div>

    <div class="form__actions">
      <button type="submit" class="btn btn--primary">更新する</button>
      <a href="{{ route('users.index') }}" class="btn btn--secondary">キャンセル</a>
    </div>
  </form>
@endsection
