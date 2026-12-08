@extends('layouts.public')

@section('title', $jobPosting->title)

@section('content')
  <h2>業務内容・応募条件</h2>
  <div class="text-box">{{ $jobPosting->description }}</div>

  <div class="button-group">
    <a href="{{ route('public.entries.create', $jobPosting->id) }}" class="btn btn--primary">この求人に応募する</a>
    <a href="{{ route('public.jobs.index') }}" class="btn btn--secondary">一覧に戻る</a>
  </div>
@endsection
