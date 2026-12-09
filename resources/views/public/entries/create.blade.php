@extends('layouts.public')

@section('title', $jobPosting->title . ' への応募')

@section('content')
  <form method="POST" action="{{ route('public.entries.store', $jobPosting->id) }}" enctype="multipart/form-data" class="form">
    @csrf

    <div class="form__group">
      <label for="name" class="form__label">氏名 <span class="form__required">*</span></label>
      <input type="text" id="name" name="name" value="{{ old('name') }}" class="form__input">
      @error('name')
        <p role="alert" class="form__error">{{ $message }}</p>
      @enderror
    </div>

    <div class="form__group">
      <label for="email" class="form__label">メールアドレス <span class="form__required">*</span></label>
      <input type="text" name="email" id="email" value="{{ old('email') }}" class="form__input">
      @error('email')
        <p role="alert" class="form__error">{{ $message }}</p>
      @enderror
    </div>

    <div class="form__group">
      <label for="phone" class="form__label">電話番号(任意)</label>
      <input type="text" id="phone" name="phone" value="{{ old('phone') }}" class="form__input">
      @error('phone')
        <p role="alert" class="form__error">{{ $message }}</p>
      @enderror
    </div>

    <div class="form__group">
      <label for="resume" class="form__label">履歴書(PDF) <span class="form__required">*</span></label>
      <input type="file" id="resume" name="resume" accept="application/pdf">
      @error('resume')
        <p role="alert" class="form__error">{{ $message }}</p>
      @enderror
    </div>

    <div class="form__actions">
      <button type="submit" class="btn btn--primary">応募する</button>
      <a href="{{ route('public.jobs.show', $jobPosting->id) }}" class="btn btn--secondary">戻る</a>
    </div>
  </form>
@endsection
