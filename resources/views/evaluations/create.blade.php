@extends('layouts.app')

@section('title', '面接評価入力')

@section('content')
  <p class="back-link"><a href="{{ route('candidacies.show', $candidacy->id) }}">← 応募者詳細に戻る</a></p>

  <p>対象応募者: {{ $candidacy->candidate->name }}({{ $candidacy->status->label() }})</p>

  @if ($evaluation !== null)
    <p class="alert alert--info">入力済みの評価があります。({{ $evaluation->updated_at->format('Y-m-d H:i') }} 更新)。保存すると内容が上書きされます。</p>
  @endif

  <form method="POST" action="{{ route('candidacies.evaluations.store', $candidacy->id) }}" class="form">
    @csrf

    {{-- 対象ラウンド(画面を開いた時点の現在ラウンド。保存時に変更されていないかを検証する) --}}
    <input type="hidden" name="round" value="{{ $round }}">
    @error('round')
      <p role="alert" class="alert alert--error">{{ $message }}</p>
    @enderror

    <div class="form__group">
      <p class="form__label">評価者</p>
      <p class="form__static">{{ auth()->user()->name }}(ログイン中)</p>
    </div>

    <fieldset class="form__fieldset">
      <legend class="form__label">評価スコア</legend>
      @foreach (range(1, 5) as $score)
        <label class="form__check">
          <input type="radio" name="score" value="{{ $score }}" @checked((int) old('score', $evaluation?->score) === $score)>
          {{ $score }}
        </label>
      @endforeach
      @error('score')
        <p role="alert" class="form__error">{{ $message }}</p>
      @enderror
    </fieldset>

    <div class="form__group">
      <label for="comment" class="form__label">所感コメント</label>
      <textarea name="comment" id="comment" rows="10" maxlength="1000" placeholder="面接での所感を入力(1000文字以内)" class="form__input form__input--wide">{{ old('comment', $evaluation?->comment) }}</textarea>
      @error('comment')
        <p role="alert" class="form__error">{{ $message }}</p>
      @enderror
    </div>

    <div class="form__actions">
      <button type="submit" class="btn btn--primary">保存する</button>
      <a href="{{ route('candidacies.show', $candidacy->id) }}" class="btn btn--secondary">キャンセル</a>
    </div>
  </form>

  <p class="note">※このラウンドを担当する他の面接官の所感は、あなたの評価保存後に応募者詳細画面で閲覧できるようになります。</p>
@endsection
