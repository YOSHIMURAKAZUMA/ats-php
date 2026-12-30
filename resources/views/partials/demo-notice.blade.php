{{-- デモの注意書き(デモ環境だけで表示する) --}}
@if (config('app.demo'))
  <div class="alert alert--info" role="note">
    <p><strong>これはポートフォリオのデモサイトです。求人や応募者は架空のものです。</strong></p>
    <p>入力した内容はデモの利用者全員に見えるため、実際の個人情報は入力しないでください。データは予告なく初期状態に戻ります。</p>
  </div>
@endif
