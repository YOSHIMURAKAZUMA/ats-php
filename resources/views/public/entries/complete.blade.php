@extends('layouts.public')

@section('title', '応募完了')

@section('content')
  <p class="alert alert--success">応募を受け付けました</p>

  <p>「{{ $jobPosting->title }}」へのご応募ありがとうございました。</p>
  <p>選考結果については、担当者よりご連絡いたします。</p>

  <div class="button-group">
    <a href="{{ route('public.jobs.index') }}" class="btn btn--secondary">求人一覧に戻る</a>
  </div>
@endsection
