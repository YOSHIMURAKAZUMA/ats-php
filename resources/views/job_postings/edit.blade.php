@extends('layouts.app')

@section('title', '求人票編集')

@section('content')
  <form action="{{ route('job-postings.update', $jobPosting) }}" method="POST" class="form">
    @csrf
    @method('PUT')

    <div class="form__group">
      <label for="title" class="form__label">求人タイトル</label>
      <input type="text" name="title" id="title" value="{{ old('title', $jobPosting->title) }}" class="form__input">
      @error('title')
        <p role="alert" class="form__error">{{ $message }}</p>
      @enderror
    </div>

    <div class="form__group">
      <label for="description" class="form__label">業務内容・応募条件</label>
      <textarea name="description" id="description" rows="10" class="form__input form__input--wide">{{ old('description', $jobPosting->description) }}</textarea>
      @error('description')
        <p role="alert" class="form__error">{{ $message }}</p>
      @enderror
    </div>

    <div class="form__actions">
      <button type="submit" class="btn btn--primary">更新する</button>
      <a href="{{ route('job-postings.index') }}" class="btn btn--secondary">キャンセル</a>
    </div>
  </form>
@endsection
