@extends('layouts.app')

@section('title', '求人票登録')

@section('content')
  <form action="{{ route('job-postings.store') }}" method="POST" class="form">
    @csrf

    <div class="form__group">
      <label for="title" class="form__label">求人タイトル</label>
      <input type="text" name="title" id="title" value="{{ old('title') }}" class="form__input">
      @error('title')
        <p role="alert" class="form__error">{{ $message }}</p>
      @enderror
    </div>

    <div class="form__group">
      <label for="description" class="form__label">業務内容・応募条件</label>
      <textarea name="description" id="description" rows="10" class="form__input form__input--wide">{{ old('description') }}</textarea>
      @error('description')
        <p role="alert" class="form__error">{{ $message }}</p>
      @enderror
    </div>

    <div class="form__actions">
      <button type="submit" class="btn btn--primary">登録する</button>
      <a href="{{ route('job-postings.index') }}" class="btn btn--secondary">キャンセル</a>
    </div>
  </form>

  <p class="note">※登録直後のステータスは「下書き」になります</p>
@endsection
