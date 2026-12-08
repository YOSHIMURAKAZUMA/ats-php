@extends('layouts.public')

@section('title', '採用情報 - 募集中の求人一覧')

@section('content')
  @forelse ($jobPostings as $jobPosting)
    <div class="job-card">
      <h2 class="job-card__title">
        <a href="{{ route('public.jobs.show', $jobPosting->id) }}">{{ $jobPosting->title }}</a>
      </h2>
      <a href="{{ route('public.jobs.show', $jobPosting->id) }}" class="btn btn--secondary btn--small">詳細を見る</a>
    </div>
  @empty
    <p>現在、募集中の求人はありません。</p>
  @endforelse
@endsection
