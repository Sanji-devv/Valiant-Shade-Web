@extends('valiant-shade.layouts/layoutMaster')

@section('title', __('Guild Quest Board - Valiant Shade'))

@section('vendor-style')
@vite([
  'resources/valiant-shade/assets/vendor/libs/sweetalert2/sweetalert2.scss'
], 'static/valiant-shade/build')
@endsection

@php
  $boardArt = asset('static/valiant-shade/assets/img/quest-board');
@endphp

@section('page-style')
<link href="https://fonts.googleapis.com/css2?family=Alegreya:ital,wght@0,500;0,700;0,800;1,500&family=Cinzel:wght@700&display=swap" rel="stylesheet">
<style>
  /* Medieval quest board: torn parchments nailed to an oak board. Deliberately not the Vuexy look. */
  :root {
    /* These five are changed by the colour settings window. */
    --parchment-bg: #ecd9ae;
    --parchment-text: #2b1a0c;
    --parchment-desc: #3d2815;
    --uygunluk-label-color: #86130f;
    --qb-art-paper: url('{{ $boardArt }}/parchment-texture.webp');
    --qb-art-wood: url('{{ $boardArt }}/wood-planks.webp');
    --qb-title: 'Cinzel', Georgia, serif;
    --qb-display: 'Alegreya', Georgia, 'Times New Roman', serif;
    --qb-text: 'Alegreya', Georgia, 'Times New Roman', serif;
    --qb-rule: color-mix(in srgb, var(--parchment-text) 38%, transparent);
    --qb-red: #86130f;
    --qb-green: #14531f;
    --qb-blue: #14377a;
    --qb-purple: #561a80;
    --qb-grey: #45403a;
    /* Torn paper outlines. Percentages follow the sheet, pixels keep the tears the same size. */
    --qb-tear-0: polygon(2.6% 4.2px, 4.9% 3.3px, 8.2% 3.5px, 10.8% 5.7px, 14.4% 4.3px, 18.1% 5.4px, 20.6% 3.8px, 25% 8.8px, 29.1% 6.5px, 31.2% 3px, 34.2% 3.7px, 37.2% 2.7px, 41.7% 0.6px, 45.2% 2px, 48.4% 3.2px, 50.7% 0.4px, 53.9% 0px, 57.9% 2px, 60.8% 1.3px, 65% 0px, 67.7% 10px, 71.5% 0.5px, 76.1% 1.9px, 79.2% 4.5px, 81.9% 3.7px, 84.1% 5.1px, 88.4% 4.6px, 90.7% 4.5px, 95.6% 4.2px, 98% 3px, calc(100% - 3.5px) 1.7%, calc(100% - 2.7px) 4.9%, calc(100% - 2.9px) 7.3%, calc(100% - 1.6px) 11.6%, calc(100% - 0.6px) 13.1%, calc(100% - 2px) 18%, calc(100% - 0.1px) 19.8%, calc(100% - 0.1px) 22.4%, calc(100% - 0.8px) 26.3%, calc(100% - 1.4px) 28.9%, calc(100% - 2.4px) 33.5%, calc(100% - 2.6px) 35.5%, calc(100% - 2.8px) 38%, calc(100% - 3.8px) 42.3%, calc(100% - 2px) 46%, calc(100% - 2.1px) 47.5%, calc(100% - 1.5px) 52.6%, calc(100% - 3.2px) 54%, calc(100% - 3.4px) 56.8%, calc(100% - 5.7px) 60.5%, calc(100% - 6.5px) 63.5%, calc(100% - 5px) 67.6%, calc(100% - 5px) 71.1%, calc(100% - 4.6px) 74.4%, calc(100% - 4.7px) 77%, calc(100% - 4.9px) 79.3%, calc(100% - 4.3px) 81.9%, calc(100% - 6.5px) 86.8%, calc(100% - 5.6px) 89.2%, calc(100% - 5.7px) 92.3%, calc(100% - 7px) 96%, calc(100% - 3.8px) 98.8%, 98.7% calc(100% - 4.2px), 95.4% calc(100% - 4.6px), 91.4% calc(100% - 3.1px), 88.4% calc(100% - 3.6px), 85.1% calc(100% - 4.4px), 80.8% calc(100% - 3.8px), 78.5% calc(100% - 9.8px), 75.2% calc(100% - 1.4px), 72.5% calc(100% - 1.2px), 68.5% calc(100% - 3px), 64% calc(100% - 4.1px), 62.5% calc(100% - 4.2px), 58.6% calc(100% - 3.4px), 54.3% calc(100% - 3.3px), 52.1% calc(100% - 3px), 47.4% calc(100% - 2px), 45.1% calc(100% - 4.1px), 42.1% calc(100% - 3.9px), 37.8% calc(100% - 7px), 35.5% calc(100% - 7.1px), 31.3% calc(100% - 5.7px), 27.6% calc(100% - 5.1px), 25.7% calc(100% - 5.7px), 21.8% calc(100% - 4.1px), 19.3% calc(100% - 7.1px), 16% calc(100% - 6.8px), 10.7% calc(100% - 11.5px), 8.6% calc(100% - 4.8px), 4.8% calc(100% - 7.2px), 2.6% calc(100% - 5.6px), 1.5px 98.4%, 2.3px 95.1%, 2.2px 91.9%, 4px 88.8%, 3.9px 85.6%, 3.1px 83.7%, 3.5px 80.1%, 5.4px 77.3%, 6.1px 74.2%, 5px 70%, 6.6px 66.2%, 13.5px 63.1%, 6.6px 59.9%, 5.6px 57.5%, 5.1px 53.8%, 6.2px 51.6%, 6.7px 47.8%, 6.2px 46.3%, 6.8px 41.6%, 7px 39.7%, 6.3px 36.7%, 4px 31.7%, 5.2px 30.5%, 7px 25.6%, 5.4px 24%, 3.3px 19.7%, 3.6px 16.2%, 2.7px 15.1%, 4.8px 11.3%, 4.8px 8.4%, 4.1px 4.6%, 2.9px 1.5%);
    --qb-tear-1: polygon(3% 3.2px, 6% 2.2px, 7.8% 2.6px, 13.3% 0.4px, 16.1% 1.9px, 18.7% 1.2px, 22.8% 1.4px, 27.7% 2.6px, 30.8% 7.7px, 34.5% 7.3px, 37.3% 1px, 40.4% 2.3px, 44.1% 0.2px, 49.2% 0.1px, 52.1% 1.5px, 54.6% 2.2px, 59.6% 2.8px, 61.8% 2.8px, 64.9% 4.3px, 69.1% 3.2px, 72.5% 4.5px, 76.2% 2.3px, 80.1% 3px, 83% 1.9px, 86.3% 0.6px, 90.5% 1.7px, 94.8% 8.8px, 99.2% 1.6px, calc(100% - 3.5px) 0.7%, calc(100% - 3.1px) 3.7%, calc(100% - 2.7px) 6.6%, calc(100% - 5.2px) 9.5%, calc(100% - 4.8px) 13.3%, calc(100% - 3.7px) 15.7%, calc(100% - 6.4px) 19%, calc(100% - 4.6px) 21.5%, calc(100% - 4.5px) 24.5%, calc(100% - 2.3px) 28.9%, calc(100% - 3.9px) 30.9%, calc(100% - 2.4px) 33.6%, calc(100% - 1.3px) 36%, calc(100% - 1.2px) 38.8%, calc(100% - 1.1px) 42%, calc(100% - 1.3px) 44.9%, calc(100% - 1px) 47.7%, calc(100% - 0.6px) 51.4%, calc(100% - 0px) 53.7%, calc(100% - 1.9px) 58.3%, calc(100% - 2.5px) 59.5%, calc(100% - 3.2px) 63.5%, calc(100% - 2.2px) 65.3%, calc(100% - 1.7px) 68.7%, calc(100% - 1.9px) 71.5%, calc(100% - 3.3px) 74.6%, calc(100% - 1.2px) 77.6%, calc(100% - 2.5px) 80%, calc(100% - 5.5px) 84.1%, calc(100% - 5.5px) 87.1%, calc(100% - 4px) 89.1%, calc(100% - 4.6px) 92.3%, calc(100% - 5px) 96.4%, calc(100% - 4.5px) 98.6%, 97.2% calc(100% - 3.2px), 93.9% calc(100% - 11.1px), 90.3% calc(100% - 5.8px), 86.8% calc(100% - 3.9px), 83.1% calc(100% - 4.2px), 79.9% calc(100% - 4.1px), 77.8% calc(100% - 1.6px), 74.2% calc(100% - 2.4px), 70.3% calc(100% - 0.9px), 64.9% calc(100% - 1.8px), 61.8% calc(100% - 1.1px), 59.7% calc(100% - 1.1px), 55.3% calc(100% - 2px), 50.7% calc(100% - 2.2px), 48.3% calc(100% - 0.6px), 43.6% calc(100% - 5.9px), 42% calc(100% - 0.1px), 38.2% calc(100% - 2.8px), 32.9% calc(100% - 2.3px), 31% calc(100% - 1px), 26.3% calc(100% - 3px), 24.5% calc(100% - 5.1px), 20.5% calc(100% - 4.3px), 15% calc(100% - 5.5px), 12.9% calc(100% - 6.3px), 7.8% calc(100% - 6.6px), 5.1% calc(100% - 7.1px), 0.9% calc(100% - 13.9px), 2.4px 98.4%, 2.4px 96.2%, 4.7px 92.8%, 5.4px 89.2%, 6.6px 85.8%, 6.5px 83.7%, 4.4px 80%, 3.7px 77%, 13.5px 75.1%, 5.4px 71.3%, 5.1px 68.2%, 6.6px 66.7%, 5.4px 64.2%, 5.1px 59.4%, 5.6px 57.4%, 3.4px 54.9%, 4.6px 51.2%, 3.4px 48.1%, 2.9px 46.1%, 2.8px 43.4%, 3.6px 39.1%, 5.3px 37.4%, 6.1px 33.5%, 5.7px 30.4%, 7.1px 28.8%, 4.9px 25.1%, 6px 23%, 5.6px 18.4%, 6.7px 17.1%, 4.7px 13%, 4.4px 10.7%, 5.3px 6.7%, 6.8px 4.4%, 6.9px 2.1%);
    --qb-tear-2: polygon(0.8% 3.1px, 5.2% 2.7px, 8.6% 2.5px, 11.9% 2.6px, 14.3% 1.7px, 17.2% 1px, 21.2% 3.4px, 22.9% 2.7px, 26.6% 9.1px, 30.2% 0.4px, 31.9% 2.2px, 36.1% 2.9px, 39.5% 1.5px, 42.8% 4px, 45.3% 3.1px, 49.5% 2.9px, 50.5% 4.4px, 54.6% 6.5px, 58.4% 5.6px, 59.9% 4.6px, 64.6% 4.8px, 67.8% 3.9px, 70% 4.1px, 74.4% 1.4px, 76.4% 9.9px, 79.2% 4.7px, 83.7% 4.8px, 85.4% 5.8px, 88.3% 7.1px, 91.3% 6px, 94.9% 5.1px, 98.5% 5.8px, calc(100% - 2.5px) 1.7%, calc(100% - 1.3px) 5.4%, calc(100% - 0.3px) 8.2%, calc(100% - 2.9px) 11.5%, calc(100% - 0.9px) 14.4%, calc(100% - 1.7px) 17.5%, calc(100% - 2.6px) 20.5%, calc(100% - 11.8px) 24.1%, calc(100% - 3.2px) 29.1%, calc(100% - 2.4px) 31%, calc(100% - 7.9px) 36%, calc(100% - 3.3px) 39.1%, calc(100% - 3.4px) 42.3%, calc(100% - 5px) 46.2%, calc(100% - 4.9px) 48.2%, calc(100% - 6px) 52.6%, calc(100% - 5px) 54.6%, calc(100% - 5.3px) 57.2%, calc(100% - 3.8px) 60.8%, calc(100% - 4.4px) 64%, calc(100% - 6.8px) 68.4%, calc(100% - 6.2px) 70.7%, calc(100% - 6.7px) 73.9%, calc(100% - 5.4px) 78.6%, calc(100% - 7px) 82.4%, calc(100% - 5.1px) 84.9%, calc(100% - 6.3px) 88.3%, calc(100% - 6.3px) 92.7%, calc(100% - 5.8px) 94.2%, calc(100% - 4.8px) 98.9%, 97.5% calc(100% - 3px), 94.3% calc(100% - 2.2px), 92.1% calc(100% - 2.6px), 88.5% calc(100% - 0.4px), 84.9% calc(100% - 1.8px), 82.6% calc(100% - 1px), 78.9% calc(100% - 2.6px), 77.7% calc(100% - 2.9px), 74.4% calc(100% - 3.2px), 69.2% calc(100% - 3.2px), 66.3% calc(100% - 5.5px), 63.8% calc(100% - 6.3px), 59.9% calc(100% - 6.8px), 58.7% calc(100% - 4.9px), 53.7% calc(100% - 5.8px), 52.3% calc(100% - 4.3px), 49.4% calc(100% - 6.4px), 45.6% calc(100% - 5.3px), 42.5% calc(100% - 5.9px), 38.7% calc(100% - 4.8px), 35.4% calc(100% - 4.1px), 32.9% calc(100% - 6.2px), 30.6% calc(100% - 4.1px), 25.5% calc(100% - 5.1px), 24% calc(100% - 5.6px), 21.3% calc(100% - 5.4px), 18.1% calc(100% - 6px), 15.1% calc(100% - 4.5px), 10.5% calc(100% - 10px), 7.6% calc(100% - 2.8px), 4.6% calc(100% - 3.3px), 0.7% calc(100% - 4.2px), 3.5px 98%, 2.6px 95.6%, 4.9px 90.9%, 4.7px 87.4%, 7.1px 86%, 4.9px 81.6%, 5.4px 78.4%, 4.3px 75.2%, 3px 71.4%, 1.8px 69.2%, 2.3px 64.4%, 0.2px 61.6%, 0.9px 59%, 2px 55.9%, 0.3px 51.9%, 2.7px 49.3%, 1.5px 45.8%, 1.4px 42.7%, 0.2px 39.1%, 1.4px 34.3%, 2.1px 31%, 12.9px 27.4%, 1.9px 24.4%, 1.2px 22.5%, 10px 18.6%, 5.1px 15.5%, 4.3px 12.5%, 2.3px 9.3%, 2.3px 4.8%, 1.1px 1.6%);
    --qb-tear-wide: polygon(0.7% 3.8px, 1.9% 4.5px, 2.6% 5.3px, 3.7% 4.4px, 4.7% 3.4px, 5.4% 3.6px, 6.8% 5.9px, 8% 4.6px, 9.1% 4.9px, 10.2% 5px, 11.1% 5.1px, 12.1% 5.4px, 12.8% 6.4px, 13.8% 5px, 14.9% 4.7px, 16.5% 4.3px, 17% 5.1px, 18.6% 4.6px, 19.5% 5.8px, 20.2% 5.6px, 21.1% 3.2px, 22.7% 5.1px, 23.6% 3.2px, 24.8% 3.2px, 25.8% 1.5px, 26.9% 1.4px, 27.9% 1.8px, 28.4% 2.9px, 29.8% 0.7px, 30.9% 0.5px, 31.6% 0.2px, 32.7% 1.5px, 33.6% 0.7px, 34.9% 0.9px, 36% 1.8px, 37.1% 2px, 38% 1.5px, 39.1% 0.6px, 40.4% 0.5px, 41.4% 2.1px, 42.3% 1px, 43.4% 5.9px, 44% 1.6px, 45.1% 2.1px, 46.5% 2.3px, 47.7% 0.8px, 48.6% 3.8px, 49.6% 4.5px, 50.6% 4.5px, 51.3% 3.7px, 52.7% 3.9px, 53.8% 6.3px, 55% 6.2px, 56% 5.9px, 56.8% 5.5px, 57.5% 3.4px, 59.1% 4.5px, 60.2% 3.6px, 61.2% 4px, 62.2% 5.4px, 63.3% 4.2px, 64.1% 5.1px, 65% 3.9px, 65.9% 1.7px, 67% 0.8px, 68.4% 0.5px, 69.1% 2.1px, 70.1% 0.7px, 71.7% 0.7px, 72.2% 1.2px, 73.7% 4.7px, 74.6% 5px, 75.2% 5.2px, 76.6% 2.4px, 77.7% 5.8px, 78.3% 2.1px, 80% 3.7px, 80.4% 2.3px, 81.6% 3.5px, 82.5% 4.5px, 84.2% 3.9px, 85.2% 3px, 86% 4.4px, 86.7% 3.7px, 87.7% 2px, 89% 4.3px, 90.4% 6.1px, 90.9% 7.3px, 91.8% 6.5px, 93.2% 4.6px, 94.4% 5px, 95.1% 3.5px, 96.3% 3.6px, 97.1% 3.4px, 98.7% 4.3px, 99.3% 4.2px, calc(100% - 1.6px) 3.9%, calc(100% - 1.6px) 10.7%, calc(100% - 1.4px) 19.9%, calc(100% - 2.6px) 24.4%, calc(100% - 2.5px) 30.6%, calc(100% - 0.5px) 39.4%, calc(100% - 0.9px) 46.7%, calc(100% - 2.9px) 54.2%, calc(100% - 1.3px) 58.9%, calc(100% - 1.1px) 68%, calc(100% - 3.6px) 73.2%, calc(100% - 2.6px) 80.8%, calc(100% - 0px) 88.3%, calc(100% - 0.3px) 96.1%, 99.1% calc(100% - 1.8px), 98.4% calc(100% - 2.5px), 97.2% calc(100% - 1.5px), 96.6% calc(100% - 0px), 95.5% calc(100% - 1.9px), 94.1% calc(100% - 2px), 93.6% calc(100% - 1.4px), 92.3% calc(100% - 0px), 91.2% calc(100% - 2.1px), 89.9% calc(100% - 0.3px), 89.3% calc(100% - 0.1px), 88.3% calc(100% - 0px), 86.8% calc(100% - 4.9px), 85.8% calc(100% - 0px), 84.6% calc(100% - 1.5px), 83.8% calc(100% - 1.8px), 82.7% calc(100% - 3.2px), 81.6% calc(100% - 2.7px), 80.8% calc(100% - 1px), 80% calc(100% - 0.3px), 78.9% calc(100% - 0.6px), 77.5% calc(100% - 0.8px), 76.4% calc(100% - 1.2px), 75.2% calc(100% - 0.3px), 74.7% calc(100% - 0.2px), 73.3% calc(100% - 1.9px), 72.1% calc(100% - 1.5px), 71.2% calc(100% - 3px), 70.2% calc(100% - 4.9px), 69.4% calc(100% - 2.1px), 68.4% calc(100% - 2.1px), 67.5% calc(100% - 2.1px), 66.4% calc(100% - 1.7px), 65.1% calc(100% - 1.7px), 64.2% calc(100% - 0.8px), 63.2% calc(100% - 2px), 61.8% calc(100% - 1.6px), 61.1% calc(100% - 1.1px), 60.1% calc(100% - 1.4px), 59% calc(100% - 0.7px), 58% calc(100% - 1.8px), 57.1% calc(100% - 3.5px), 56% calc(100% - 3.8px), 54.5% calc(100% - 3.2px), 53.7% calc(100% - 5.2px), 52.6% calc(100% - 5.2px), 51.3% calc(100% - 3.2px), 50.4% calc(100% - 5.1px), 49.2% calc(100% - 2.1px), 48.1% calc(100% - 1.4px), 47.1% calc(100% - 2.9px), 46.5% calc(100% - 1.1px), 45.5% calc(100% - 1px), 44.5% calc(100% - 0.7px), 43.6% calc(100% - 3.3px), 42.4% calc(100% - 4.6px), 40.9% calc(100% - 5.5px), 40.2% calc(100% - 6px), 39.1% calc(100% - 5.9px), 38.3% calc(100% - 4.2px), 37.2% calc(100% - 6.1px), 36.1% calc(100% - 4.2px), 35% calc(100% - 5.5px), 33.7% calc(100% - 5.2px), 32.7% calc(100% - 2.6px), 32% calc(100% - 4.3px), 30.4% calc(100% - 4.4px), 29.6% calc(100% - 2.3px), 28.3% calc(100% - 1px), 27.4% calc(100% - 5.7px), 26.9% calc(100% - 0.8px), 25.6% calc(100% - 0px), 24.5% calc(100% - 1.1px), 23.7% calc(100% - 2.1px), 22.1% calc(100% - 1.5px), 21.4% calc(100% - 1.6px), 20% calc(100% - 0.9px), 19.6% calc(100% - 2.1px), 18.1% calc(100% - 1.6px), 17% calc(100% - 0.1px), 16.5% calc(100% - 1.3px), 14.8% calc(100% - 0.4px), 13.9% calc(100% - 1.6px), 13.2% calc(100% - 1.2px), 11.9% calc(100% - 2px), 10.8% calc(100% - 3.3px), 9.7% calc(100% - 1.5px), 8.9% calc(100% - 1.8px), 7.5% calc(100% - 1px), 6.8% calc(100% - 1.9px), 5.9% calc(100% - 2.9px), 4.8% calc(100% - 2.7px), 3.8% calc(100% - 4.4px), 2.3% calc(100% - 3px), 1.3% calc(100% - 2.9px), 0.7% calc(100% - 4.2px), 4.8px 94.7%, 2.6px 87%, 0.3px 81.5%, 2.1px 74.8%, 2.3px 66.6%, 0.9px 58.3%, 0.5px 52.5%, 1.3px 45.5%, 2.9px 40.2%, 1.6px 31.9%, 3.6px 24%, 4.2px 18.3%, 5.3px 10.5%, 4.8px 4.2%);
    --qb-tear-tag: polygon(3% 5.2px, 9.2% 6px, 11.8% 4.8px, 17.6% 5.8px, 22.9% 3.6px, 29.1% 4.9px, 31.8% 1.7px, 38.8% 1.5px, 42.7% 3.5px, 48.3% 3.3px, 52.4% 2.8px, 56.7% 0.8px, 64.1% 0.6px, 65.8% 2.1px, 72.4% 2.1px, 77.5% 1.4px, 81.3% 0.9px, 87.3% 4px, 93.4% 1.7px, 96% 3.3px, calc(100% - 3.5px) 12.1%, calc(100% - 2px) 22.9%, calc(100% - 3.3px) 35.1%, calc(100% - 0.6px) 49.6%, calc(100% - 3.9px) 67.9%, calc(100% - 2.4px) 79.2%, calc(100% - 0.2px) 96.3%, 97.9% calc(100% - 1.3px), 91% calc(100% - 0.7px), 87.9% calc(100% - 1.3px), 81.1% calc(100% - 0.8px), 77.2% calc(100% - 2.2px), 72.8% calc(100% - 2.3px), 66.6% calc(100% - 2.5px), 64.1% calc(100% - 0.8px), 57.4% calc(100% - 0.1px), 53% calc(100% - 1px), 48.3% calc(100% - 2.5px), 43.2% calc(100% - 1.3px), 38% calc(100% - 3.2px), 32.4% calc(100% - 4.6px), 26.8% calc(100% - 1.8px), 21.5% calc(100% - 1.1px), 17.4% calc(100% - 0.7px), 14.2% calc(100% - 0px), 6.1% calc(100% - 1.8px), 1.1% calc(100% - 2.8px), 3.3px 96%, 3.6px 80.4%, 1.7px 67.7%, 4.6px 50.4%, 4.2px 34.5%, 4.8px 24.1%, 3.6px 11.4%);
  }
  :root[data-parchment-tone="dark"] {
    --qb-red: #ff9c8a;
    --qb-green: #93dd97;
    --qb-blue: #a3c6ff;
    --qb-purple: #dcb0ff;
    --qb-grey: #d5cdbf;
  }

  /* app.css gives spans, paragraphs and cells this variable, so the page fonts are set through it. */
  .medieval-board, .qb-modal, .swal2-popup { --bs-font-sans-serif: var(--qb-text); }
  .stamp-tag, .qb-tag, .qb-ledger-title, [data-guild-roster-count] { --bs-font-sans-serif: var(--qb-display); }
  /* Alegreya's default figures are old-style; full-height ones are easier to read. */
  .medieval-board.medieval-board *, .qb-modal.qb-modal *, .swal2-popup.swal2-modal * { font-variant-numeric: lining-nums !important; }

  /* ---------- The oak board ---------- */
  .medieval-board {
    position: relative;
    isolation: isolate;
    padding: clamp(1.75rem, 3vw, 2.75rem) clamp(1rem, 2.4vw, 2.25rem);
    border: 16px solid transparent;
    border-radius: 6px;
    background:
      radial-gradient(ellipse at 50% 12%, rgba(255, 196, 110, .16), transparent 62%) padding-box,
      var(--qb-art-wood) center top / 1200px padding-box,
      linear-gradient(rgba(18, 9, 3, .58), rgba(18, 9, 3, .58)) border-box,
      var(--qb-art-wood) 40px 60px / 900px border-box;
    box-shadow: 0 14px 34px rgba(0, 0, 0, .42), inset 0 0 70px rgba(0, 0, 0, .62), inset 0 0 0 2px rgba(0, 0, 0, .75);
    color: #f3e2bc;
    color-scheme: light;
    font-family: var(--qb-text);
    font-size: 1.125rem;
    font-weight: 500;
    line-height: 1.42;
  }
  .board-corner {
    position: absolute;
    width: 62px;
    height: 62px;
    z-index: 3;
    pointer-events: none;
    background:
      radial-gradient(circle at 10px 10px, #a89a86 0 1px, #4d443a 2px 5px, transparent 6px),
      radial-gradient(circle at 50px 10px, #a89a86 0 1px, #4d443a 2px 4px, transparent 5px),
      radial-gradient(circle at 10px 50px, #a89a86 0 1px, #4d443a 2px 4px, transparent 5px),
      linear-gradient(135deg, #4a433c, #1f1b18 55%, #37312b);
    clip-path: polygon(0 0, 100% 0, calc(100% - 6px) 20px, 20px 20px, 20px calc(100% - 6px), 0 100%);
  }
  .corner-tl { top: -16px; left: -16px; }
  .corner-tr { top: -16px; right: -16px; transform: scaleX(-1); }
  .corner-bl { bottom: -16px; left: -16px; transform: scaleY(-1); }
  .corner-br { bottom: -16px; right: -16px; transform: scale(-1); }

  /* ---------- A sheet of parchment ---------- */
  .qb-paper {
    --qb-tear: var(--qb-tear-0);
    position: relative;
    isolation: isolate;
    color: var(--parchment-text);
  }
  .qb-sheet {
    position: absolute;
    inset: 0;
    z-index: -1;
    pointer-events: none;
    filter: drop-shadow(0 2px 1px rgba(0, 0, 0, .45)) drop-shadow(0 9px 9px rgba(0, 0, 0, .42));
  }
  .qb-sheet::before,
  .qb-sheet::after {
    content: "";
    position: absolute;
    inset: 0;
    clip-path: var(--qb-tear);
  }
  /* The singed rim shows around the paper. */
  .qb-sheet::before { background: color-mix(in srgb, var(--parchment-bg) 34%, #4a2a10); }
  :root[data-parchment-tone="dark"] .qb-sheet::before { background: #b98f58; }
  .qb-sheet::after {
    inset: 1.5px 2px 2.5px 1.5px;
    background-color: var(--parchment-bg);
    background-image: var(--qb-art-paper);
    background-position: var(--qb-grain, 0 0);
    background-blend-mode: multiply;
    box-shadow: inset 0 0 34px rgba(120, 70, 20, .42), inset 0 0 9px rgba(84, 44, 10, .46);
  }
  .qb-tear-1 { --qb-tear: var(--qb-tear-1); }
  .qb-tear-2 { --qb-tear: var(--qb-tear-2); }
  .qb-tear-wide { --qb-tear: var(--qb-tear-wide); }
  .qb-tear-tag { --qb-tear: var(--qb-tear-tag); }
  .qb-flip > .qb-sheet { transform: scaleX(-1); }
  .qb-nail {
    position: absolute;
    top: 7px;
    left: 50%;
    z-index: 2;
    width: 19px;
    height: 18px;
    margin-left: -9px;
    background:
      linear-gradient(135deg, rgba(255, 255, 255, .55), transparent 42%),
      conic-gradient(from 40deg, #6a6058, #2b2521 25%, #15110e 50%, #4a423b 75%, #6a6058);
    clip-path: polygon(22% 4%, 76% 0, 100% 30%, 94% 78%, 64% 100%, 20% 93%, 0 62%, 5% 24%);
  }
  .qb-nail-wrap {
    position: absolute;
    inset: 0;
    pointer-events: none;
    filter: drop-shadow(2px 4px 2px rgba(30, 12, 0, .62));
  }
  .qb-flourish {
    height: 11px;
    margin: 0;
    border: 0;
    opacity: 1;
    color: var(--parchment-text);
    background:
      radial-gradient(circle at 50% 50%, var(--qb-red) 0 3.5px, transparent 4px),
      radial-gradient(circle at calc(50% - 13px) 50%, currentColor 0 1.6px, transparent 2px),
      radial-gradient(circle at calc(50% + 13px) 50%, currentColor 0 1.6px, transparent 2px),
      linear-gradient(90deg, transparent, var(--qb-rule) 12%, var(--qb-rule) calc(50% - 22px), transparent calc(50% - 21px), transparent calc(50% + 21px), var(--qb-rule) calc(50% + 22px), var(--qb-rule) 88%, transparent) center / 100% 1.5px no-repeat;
  }

  /* ---------- Title scroll ---------- */
  .medieval-banner {
    max-width: 900px;
    margin: 0 auto 2.25rem;
    padding: 1.35rem clamp(2.1rem, 6vw, 4.25rem) 1.5rem;
    text-align: center;
  }
  .medieval-banner .qb-sheet { inset: 5px 14px; }
  .medieval-banner .qb-sheet::after { box-shadow: inset 34px 0 26px -18px rgba(70, 36, 8, .72), inset -34px 0 26px -18px rgba(70, 36, 8, .72), inset 0 0 22px rgba(120, 70, 20, .42); }
  .medieval-banner::before,
  .medieval-banner::after,
  .qb-roller {
    content: "";
    position: absolute;
    top: -9px;
    bottom: -9px;
    width: 24px;
    border-radius: 8px;
    background:
      linear-gradient(#c08a3e, #6d4513) center top / 100% 13px no-repeat,
      linear-gradient(#c08a3e, #6d4513) center bottom / 100% 13px no-repeat,
      linear-gradient(90deg, #2a1407, #8f5527 34%, #b97b40 46%, #6b3a17 68%, #1f0e04);
    box-shadow: 0 7px 11px rgba(0, 0, 0, .55);
  }
  .medieval-banner::before { left: 0; }
  .medieval-banner::after { right: 0; }
  .medieval-banner h1 {
    margin: 0;
    color: var(--parchment-text);
    font: 700 clamp(1.3rem, 3vw, 1.95rem)/1.15 var(--qb-title);
    text-wrap: balance;
  }
  .medieval-banner .qb-flourish { max-width: 420px; margin: .55rem auto 0; }

  /* ---------- Guild register: totals, roster, ink legend ---------- */
  .qb-register { margin-bottom: 1.5rem; padding: 1.9rem clamp(1.1rem, 2.6vw, 2.2rem) 1.6rem; }
  .qb-totals { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); margin: 0 0 1.1rem; }
  .qb-total { display: grid; grid-template-columns: auto minmax(0, 1fr); align-items: center; column-gap: .8rem; padding: .1rem 1rem; border-left: 1.5px solid var(--qb-rule); }
  .qb-total:first-child { padding-left: 0; border-left: 0; }
  .qb-total dd { margin: 0; }
  .qb-total .qb-total-number { grid-row: span 2; min-width: 1.1em; font: 700 3.3rem/.9 var(--qb-display); text-align: center; }
  .qb-total dt { font: 700 1.28rem/1.1 var(--qb-display); align-self: end; }
  .qb-total .qb-total-note { align-self: start; color: var(--parchment-desc); font-size: 1rem; line-height: 1.2; }
  .qb-register-lines { display: grid; gap: .7rem; margin-top: .95rem; }
  .qb-register-line { display: flex; flex-wrap: wrap; align-items: center; gap: .45rem 1.05rem; }
  .qb-register-line > strong { color: var(--qb-red); font: 700 1.25rem/1 var(--qb-display); }
  .qb-rank { white-space: nowrap; }
  .qb-rank [data-guild-roster-count] {
    display: inline-block;
    min-width: 1.75em;
    padding: .12em .5em .1em;
    border-radius: 46% 54% 51% 49% / 56% 47% 53% 44%;
    background: var(--qb-rank, #45403a);
    color: #fff6df;
    font: 700 1.12rem/1.3 var(--qb-display);
    text-align: center;
  }

  /* ---------- Ink stamps ---------- */
  .qb-stamp {
    --qb-ink: var(--qb-green);
    display: inline-flex;
    align-items: center;
    gap: .25rem;
    padding: .13rem .6rem .1rem;
    border: 2px solid var(--qb-ink);
    border-radius: 4px 6px 3px 7px;
    outline: 1px solid var(--qb-ink);
    outline-offset: 1.5px;
    background: none;
    color: var(--qb-ink);
    font: 700 1.02rem/1.2 var(--qb-text);
    white-space: nowrap;
  }
  .badge-status-active { --qb-ink: var(--qb-green); }
  .badge-status-onhold { --qb-ink: var(--qb-blue); }
  .badge-status-completed { --qb-ink: var(--qb-red); }
  .badge-status-cancelled { --qb-ink: var(--qb-grey); }
  .stamp-main { --qb-kind: var(--qb-red); --qb-ribbon: #8c0f17; }
  .stamp-side { --qb-kind: var(--qb-green); --qb-ribbon: #0f5a2e; }
  .stamp-recurring { --qb-kind: var(--qb-blue); --qb-ribbon: #143f8d; }
  .stamp-member { --qb-kind: var(--qb-purple); --qb-ribbon: #561d80; }

  /* ---------- Controls ---------- */
  .qb-btn {
    position: relative;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: .45rem;
    min-height: 44px;
    padding: .4rem 1.05rem;
    border: 1px solid #170a03;
    border-radius: 5px;
    background: linear-gradient(#6a3a1b, #41200d);
    box-shadow: inset 0 1px 0 rgba(255, 214, 150, .28), 0 3px 6px rgba(0, 0, 0, .45);
    color: #fbe9c3;
    font: 700 1.08rem/1.15 var(--qb-text);
    text-align: center;
    cursor: pointer;
  }
  /* Saddle stitching. */
  .qb-btn::after { content: ""; position: absolute; inset: 4px; border: 1px dashed rgba(240, 204, 140, .5); border-radius: 3px; pointer-events: none; }
  .qb-btn:hover { background: linear-gradient(#7f4822, #522a12); }
  .qb-btn:active { box-shadow: inset 0 3px 7px rgba(0, 0, 0, .55); }
  .qb-btn.active { background: linear-gradient(#d9ab56, #a9742a); color: #2a1505; }
  .qb-btn.active::after { border-color: rgba(60, 28, 4, .5); }
  .qb-btn-wax { background: linear-gradient(#b81c28, #7d0d16); color: #fff0dc; }
  .qb-btn-wax:hover { background: linear-gradient(#cf2633, #93121c); }
  .qb-btn-ink { background: none; border: 1.5px solid var(--parchment-text); box-shadow: none; color: var(--parchment-text); }
  .qb-btn-ink::after { content: none; }
  .qb-btn-ink:hover { background: var(--parchment-text); color: var(--parchment-bg); }
  .qb-btn:disabled { opacity: .6; cursor: progress; }
  .qb-icon {
    display: inline-grid;
    place-items: center;
    width: 40px;
    height: 40px;
    padding: 0;
    border: 0;
    border-radius: 50%;
    background: none;
    color: var(--parchment-text);
    cursor: pointer;
  }
  .qb-icon:hover { background: color-mix(in srgb, var(--parchment-text) 16%, transparent); }
  .qb-icon-danger { color: var(--qb-red); }
  .qb-btn:focus-visible,
  .qb-icon:focus-visible,
  .qb-tag:focus-visible,
  .qb-stamp:focus-visible,
  .preset-card:focus-visible { outline: 3px solid #ffc861; outline-offset: 2px; }
  .qb-paper .qb-icon:focus-visible,
  .qb-paper .qb-btn-ink:focus-visible,
  .qb-paper .qb-stamp:focus-visible { outline-color: var(--qb-blue); }

  .qb-toolbar { display: flex; flex-wrap: wrap; align-items: center; justify-content: flex-end; gap: .7rem; margin-bottom: 1.1rem; }
  .qb-view-switch { display: inline-flex; gap: .35rem; }

  .medieval-tabs [data-category="all"] { padding-inline: 1.1rem; }
  .medieval-tabs { display: grid; grid-template-columns: repeat(5, minmax(0, 1fr)); gap: .9rem; margin: 0 0 1.2rem; padding: 0; list-style: none; }
  .qb-tag {
    display: flex;
    align-items: center;
    justify-content: center;
    gap: .55rem;
    width: 100%;
    min-height: 66px;
    padding: .55rem .8rem;
    border: 0;
    background: none;
    font: 700 1.22rem/1.05 var(--qb-display);
    text-align: left;
    cursor: pointer;
    transition: transform .16s ease;
  }
  .qb-tag img { flex: 0 0 auto; width: 38px; height: 38px; }
  .qb-tag b { flex: 0 0 auto; margin-left: auto; font-size: 1.55rem; font-weight: 700; }
  .qb-tag:hover { transform: translateY(2px); }
  .qb-tag .qb-sheet::after { box-shadow: inset 0 0 20px rgba(120, 70, 20, .42), inset 0 0 6px rgba(84, 44, 10, .46); }
  .qb-tag:not(.active) .qb-sheet { filter: brightness(.76) drop-shadow(0 2px 1px rgba(0, 0, 0, .45)) drop-shadow(0 6px 6px rgba(0, 0, 0, .42)); }
  .qb-tag.active { transform: translateY(5px); }
  .qb-tag.active::after {
    content: "";
    position: absolute;
    left: 12%;
    right: 12%;
    bottom: 7px;
    height: 3px;
    border-radius: 50%;
    background: var(--qb-red);
  }

  .qb-filters { margin-bottom: 2.4rem; padding: 1.1rem clamp(1.1rem, 2.4vw, 1.9rem) 1.15rem; }
  .qb-filter-grid { display: grid; grid-template-columns: minmax(0, 1.7fr) minmax(0, 1fr) minmax(0, 1fr) auto; align-items: center; gap: .5rem 1.3rem; }
  .qb-search { display: flex; align-items: center; gap: .5rem; }
  #questResultsCount { margin: 0 auto 0 .5rem; font-weight: 700; text-shadow: 0 1px 3px #000; }

  /* Writing lines instead of boxes. */
  .qb-field {
    display: block;
    width: 100%;
    min-height: 42px;
    padding: .3rem .35rem;
    border: 0;
    border-bottom: 2px solid var(--qb-rule);
    border-radius: 0;
    background: color-mix(in srgb, var(--parchment-text) 5%, transparent);
    color: var(--parchment-text);
    font: 500 1.1rem/1.35 var(--qb-text);
  }
  select.qb-field {
    appearance: none;
    padding-right: 1.6rem;
    cursor: pointer;
    background-image: linear-gradient(45deg, transparent 50%, currentColor 50%), linear-gradient(-45deg, transparent 50%, currentColor 50%);
    background-position: calc(100% - 13px) 55%, calc(100% - 7px) 55%;
    background-size: 6px 6px;
    background-repeat: no-repeat;
    text-overflow: ellipsis;
  }
  .qb-field option { background: #f0dfb6; color: #2b1a0c; }
  .qb-field::placeholder { color: var(--parchment-desc); opacity: .82; font-style: italic; }
  .qb-field:focus { outline: 0; border-bottom-color: var(--qb-red); background-color: color-mix(in srgb, var(--parchment-text) 10%, transparent); }

  /* ---------- Nailed notices ---------- */
  .quest-card-item { display: flex; align-items: flex-start; }
  .qb-notice {
    flex: 1 1 auto;
    min-width: 0;
    margin-top: var(--qb-drop, 0);
    padding: 2.2rem 1.55rem 1.15rem;
    transform: rotate(var(--qb-tilt, 0deg));
    transform-origin: 50% 12px;
    transition: transform .22s ease;
  }
  .qb-notice:hover,
  .qb-notice:focus-within { z-index: 5; transform: none; }
  .qb-notice-head { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: .5rem .8rem; margin-bottom: .75rem; }
  .stamp-tag { color: var(--qb-kind); font: 700 1.28rem/1 var(--qb-display); }
  .quest-title { margin: 0 0 .5rem; color: var(--parchment-text); font: 800 1.6rem/1.12 var(--qb-display); text-wrap: balance; overflow-wrap: anywhere; }
  .badge-member-tag { display: block; margin: -.15rem 0 .5rem; color: var(--qb-purple); font-size: 1.12rem; font-style: italic; }
  .quest-desc { margin: 0 0 .8rem; color: var(--parchment-desc); font-size: 1.14rem; line-height: 1.36; overflow-wrap: anywhere; }
  .quest-desc::first-letter { float: left; margin: .03em .08em 0 0; color: var(--qb-kind, var(--qb-red)); font: 700 3em/.8 var(--qb-title); }
  .parchment-meta { display: grid; grid-template-columns: minmax(0, 1fr) 88px; align-items: end; gap: .7rem; margin-top: .75rem; }
  .qb-terms { margin: 0; line-height: 1.28; }
  .qb-terms > div + div { margin-top: .32rem; }
  .qb-terms dt { display: inline; }
  .qb-terms dd { display: inline; margin: 0; overflow-wrap: anywhere; }
  .meta-label, .uygunluk-title { color: var(--uygunluk-label-color); font-weight: 700; }
  .qb-seal { position: relative; width: 88px; height: 106px; filter: drop-shadow(0 3px 3px rgba(30, 10, 0, .5)); }
  .qb-seal::before {
    content: "";
    position: absolute;
    left: 19px;
    top: 52px;
    width: 50px;
    height: 54px;
    background: linear-gradient(90deg, rgba(0, 0, 0, .28), transparent 16% 30%, rgba(0, 0, 0, .4) 47% 53%, transparent 70% 84%, rgba(0, 0, 0, .28)), var(--qb-ribbon);
    clip-path: polygon(8% 0, 92% 0, 100% 92%, 78% 80%, 59% 100%, 50% 22%, 41% 100%, 22% 80%, 0 92%);
  }
  .qb-seal img { position: relative; display: block; width: 88px; height: 88px; transform: rotate(var(--qb-seal-turn, 0deg)); }
  .quest-card-footer { display: flex; align-items: center; justify-content: space-between; gap: .4rem; margin-top: .8rem; padding-top: .7rem; border-top: 1.5px solid var(--qb-rule); }
  .quest-card-actions { display: flex; gap: .1rem; }
  .quest-card-footer .qb-btn { min-height: 40px; }
  .qb-notice-closed .qb-sheet { filter: saturate(.45) brightness(.86) drop-shadow(0 2px 1px rgba(0, 0, 0, .45)) drop-shadow(0 6px 6px rgba(0, 0, 0, .42)); }

  .qb-status-menu { --bs-dropdown-min-width: 11rem; padding: .35rem; border: 2px solid #4a2a10; border-radius: 3px; background: #f0dfb6; box-shadow: 0 8px 18px rgba(0, 0, 0, .5); font-family: var(--qb-text); }
  .qb-status-menu button { display: flex; align-items: center; gap: .55rem; width: 100%; min-height: 38px; padding: .25rem .6rem; border: 0; background: none; color: #2b1a0c; font-size: 1.08rem; text-align: left; cursor: pointer; }
  .qb-status-menu button:hover, .qb-status-menu button:focus-visible { background: #d9bd82; outline: 0; }
  .quest-status-dot { width: .75rem; height: .75rem; border-radius: 50%; background: var(--qb-dot); }

  .qb-empty { max-width: 560px; margin: 0 auto; padding: 2.6rem 1.8rem 1.8rem; text-align: center; }
  .qb-empty h2 { color: inherit; font: 700 1.8rem/1.1 var(--qb-display); }
  .qb-empty p { margin-bottom: 1rem; }

  /* ---------- Ledger ---------- */
  .ledger-table { padding: 1.6rem 1rem 1.5rem; }
  .qb-ledger-scroll { overflow-x: auto; }
  .ledger-table table { width: 100%; min-width: 960px; margin: 0; border-collapse: collapse; color: inherit; }
  .ledger-table th { padding: .3rem .45rem .5rem; border-bottom: 3px double var(--parchment-text); color: var(--qb-red); font: 700 1.18rem/1.05 var(--qb-display); text-align: left; vertical-align: bottom; }
  .ledger-table td { padding: .55rem .45rem; border-bottom: 1px solid var(--qb-rule); line-height: 1.22; vertical-align: middle; }
  .ledger-table :is(th, td):first-child { width: 46px; border-right: 3px double color-mix(in srgb, var(--qb-red) 60%, transparent); text-align: center; }
  .ledger-table td .stamp-tag { font-size: 1.12rem; }
  .ledger-table .qb-ledger-title { font: 700 1.26rem/1.08 var(--qb-display); }
  .ledger-table .qb-icon { width: 32px; height: 36px; }

  /* ---------- Unrolled scrolls (windows) ---------- */
  .qb-modal { color-scheme: light; font-family: var(--qb-text); font-size: 1.125rem; font-weight: 500; line-height: 1.42; }
  .qb-modal .modal-dialog { --bs-modal-width: 640px; }
  .qb-modal .modal-content { isolation: isolate; border: 0; background: none; box-shadow: none; color: var(--parchment-text); }
  .qb-modal .qb-sheet { inset: 8px 12px; }
  .qb-modal .qb-sheet::after { box-shadow: inset 0 36px 28px -18px rgba(70, 36, 8, .7), inset 0 -36px 28px -18px rgba(70, 36, 8, .7), inset 0 0 26px rgba(120, 70, 20, .45); }
  .qb-roller { position: relative; inset: auto; flex: 0 0 26px; width: 100%; background:
      linear-gradient(90deg, #c08a3e, #6d4513) left center / 15px 100% no-repeat,
      linear-gradient(90deg, #6d4513, #c08a3e) right center / 15px 100% no-repeat,
      linear-gradient(#2a1407, #8f5527 34%, #b97b40 46%, #6b3a17 68%, #1f0e04); }
  .qb-scroll-body { padding: 1.5rem clamp(1.6rem, 6vw, 3rem) 1.4rem; }
  .qb-scroll-head { display: flex; align-items: flex-start; justify-content: space-between; gap: 1rem; margin-bottom: .9rem; }
  .qb-scroll-head .modal-title { color: var(--parchment-text); font: 700 clamp(1.7rem, 5vw, 2.3rem)/1.04 var(--qb-display); overflow-wrap: anywhere; }
  .qb-scroll-head .qb-icon { flex: 0 0 auto; margin: -.2rem -.5rem 0 0; }
  .qb-scroll-foot { display: flex; flex-wrap: wrap; justify-content: flex-end; gap: .6rem; margin-top: 1.3rem; padding-top: 1rem; border-top: 1.5px solid var(--qb-rule); }
  .qb-scroll-foot .qb-push { margin-right: auto; }
  .qb-form-grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 1rem 1.3rem; }
  .qb-form-grid > .qb-span { grid-column: 1 / -1; }
  .qb-modal label, .qb-modal h3 { display: block; margin: 0 0 .1rem; color: var(--qb-red); font: 700 1.22rem/1.15 var(--qb-display); }
  .qb-modal h3 { margin-bottom: .5rem; }
  .qb-hint { margin: .3rem 0 0; color: var(--parchment-desc); font-size: 1rem; line-height: 1.3; }
  #modalInspectQuest .quest-desc { font-size: 1.24rem; line-height: 1.45; white-space: pre-line; }
  #modalInspectQuest .qb-terms { font-size: 1.18rem; }

  .qb-presets { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: .7rem; margin-bottom: 1.2rem; }
  .preset-card { padding: .7rem .8rem; border: 2px solid transparent; background-image: var(--qb-art-paper); background-blend-mode: multiply; box-shadow: 0 2px 5px rgba(0, 0, 0, .4); font: 500 1rem/1.2 var(--qb-text); text-align: center; cursor: pointer; }
  .preset-card strong { display: block; font: 700 1.25rem/1.1 var(--qb-display); }
  .preset-card.active { border-color: #a5121d; box-shadow: 0 0 0 2px #a5121d, 0 2px 5px rgba(0, 0, 0, .4); }
  .qb-color-row { display: flex; align-items: center; justify-content: space-between; gap: 1rem; padding: .45rem 0; border-bottom: 1px solid var(--qb-rule); }
  .qb-color-row label { margin: 0; }
  .qb-color-row .qb-hint { margin: 0; }
  .qb-color-row input { flex: 0 0 auto; width: 54px; height: 38px; padding: 2px; border: 2px solid var(--parchment-text); background: none; cursor: pointer; }
  #colorPreviewBox { margin-top: 1.2rem; padding: 1.2rem 1.3rem; }

  /* Confirmation and result windows on this page are parchments too. */
  .swal2-container .swal2-popup.swal2-modal {
    border: 2px solid #4a2a10;
    border-radius: 3px;
    background: var(--parchment-bg) var(--qb-art-paper);
    background-blend-mode: multiply;
    box-shadow: inset 0 0 40px rgba(120, 70, 20, .5), 0 16px 40px rgba(0, 0, 0, .6);
    color: var(--parchment-text);
    font-family: var(--qb-text);
  }
  .swal2-popup.swal2-modal .swal2-title { color: var(--parchment-text) !important; font: 700 1.95rem/1.1 var(--qb-display); }
  .swal2-popup.swal2-modal .swal2-html-container { color: var(--parchment-desc) !important; font-size: 1.15rem; }
  .swal2-popup .swal2-actions button { min-height: 44px; padding: .4rem 1.3rem; border: 1px solid #170a03; border-radius: 5px; font: 700 1.1rem/1.15 var(--qb-text); }
  .swal2-popup .swal2-actions .swal2-confirm { background: linear-gradient(#b81c28, #7d0d16) !important; color: #fff0dc !important; }
  .swal2-popup .swal2-actions .swal2-cancel { background: none !important; border-color: var(--parchment-text); color: var(--parchment-text) !important; }

  @media (max-width: 1399.98px) {
    .qb-totals { grid-template-columns: repeat(2, minmax(0, 1fr)); row-gap: 1.1rem; }
    .qb-total:nth-child(odd) { padding-left: 0; border-left: 0; }
    .medieval-tabs { grid-template-columns: repeat(6, minmax(0, 1fr)); }
    .medieval-tabs li { grid-column: span 2; }
    .medieval-tabs li:nth-child(n + 4) { grid-column: span 3; }
    .qb-filter-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); }
    .qb-search { grid-column: 1 / -1; }
    #btnResetFilters { grid-column: 1 / -1; justify-self: end; }
  }
  @media (max-width: 767.98px) {
    .qb-tear-wide { --qb-tear: var(--qb-tear-1); }
    .medieval-board { border-width: 10px; padding: 1.5rem .75rem; }
    .board-corner { width: 46px; height: 46px; }
    .corner-tl, .corner-tr { top: -10px; } .corner-bl, .corner-br { bottom: -10px; }
    .corner-tl, .corner-bl { left: -10px; } .corner-tr, .corner-br { right: -10px; }
    .medieval-banner { margin-bottom: 1.6rem; }
    .qb-total { padding: 0 .6rem; column-gap: .55rem; }
    .qb-total .qb-total-number { font-size: 2.5rem; }
    .qb-total dt { font-size: 1.02rem; }
    .qb-total .qb-total-note { display: none; }
    .medieval-tabs { grid-template-columns: repeat(2, minmax(0, 1fr)); gap: .65rem; }
    .medieval-tabs li, .medieval-tabs li:nth-child(n + 4) { grid-column: auto; }
    .medieval-tabs li:first-child { grid-column: 1 / -1; }
    .qb-tag { min-height: 58px; font-size: 1.1rem; }
    .qb-tag img { width: 32px; height: 32px; }
    .qb-toolbar { display: grid; grid-template-columns: 1fr 1fr; }
    .qb-toolbar .qb-view-switch { grid-column: 1 / -1; }
    #questResultsCount { grid-column: 1 / -1; order: 3; margin: 0; text-align: center; }
    .qb-view-switch .qb-btn { flex: 1 1 0; }
    .qb-toolbar > .qb-btn:only-of-type { grid-column: 1 / -1; }
    .qb-notice { transform: none; margin-top: 0; padding-inline: 1.3rem; }
    .qb-modal .qb-sheet { inset: 8px 5px; }
    .qb-scroll-body { padding-inline: 1.35rem; }
  }
  @media (max-width: 479.98px) {
    .qb-form-grid { grid-template-columns: minmax(0, 1fr); }
    .qb-scroll-foot { display: grid; }
    .qb-scroll-foot .qb-push { margin: 0; }
  }
  @media (max-width: 374.98px) {
    .qb-notice { padding-inline: 1rem; }
    .qb-icon { width: 34px; }
    .quest-card-footer .qb-btn { padding-inline: .7rem; }
    .medieval-tabs, .medieval-tabs li { display: block; }
    .medieval-tabs li + li { margin-top: .6rem; }
    .qb-totals { grid-template-columns: minmax(0, 1fr); row-gap: .7rem; }
    .qb-total { padding: 0; border: 0; grid-template-columns: 3.6rem minmax(0, 1fr); }
    .qb-btn { padding-inline: .6rem; }
  }
  @media (prefers-reduced-motion: reduce) {
    .qb-notice, .qb-tag { transition: none; }
  }
</style>
@endsection

@section('vendor-script')
@vite([
  'resources/valiant-shade/assets/vendor/libs/sweetalert2/sweetalert2.js'
], 'static/valiant-shade/build')
@endsection

@section('content')
@php
  $statusLabels = [
    'active' => __('Active'),
    'on_hold' => __('On Hold'),
    'completed' => __('Completed'),
    'cancelled' => __('Cancelled'),
  ];
  $statusClasses = [
    'active' => 'badge-status-active',
    'on_hold' => 'badge-status-onhold',
    'completed' => 'badge-status-completed',
    'cancelled' => 'badge-status-cancelled',
  ];
  $kinds = [
    'main' => ['label' => __('Main Quest'), 'class' => 'stamp-main'],
    'side' => ['label' => __('Side Quest'), 'class' => 'stamp-side'],
    'recurring' => ['label' => __('Recurring Quest / Patrol'), 'class' => 'stamp-recurring'],
    'character' => ['label' => __('Member Request'), 'class' => 'stamp-member'],
  ];
  $eligibilityLabels = [
    'all_ranks' => __('All Ranks'),
    'candidate_member' => __('Candidate / Member'),
    'member_senior' => __('Member / Senior'),
    'senior_expert' => __('Senior / Expert'),
    'expert' => __('Expert Only'),
  ];

  // Stored records keep the wording of the language they were created in, so known words are shown in the current one.
  $localized = fn (?string $value, array $known, string $key): string => blank($value) || in_array($value, $known, true) ? __($key) : $value;

  $boardQuests = $quests->map(function (array $q) use ($statusLabels, $statusClasses, $kinds, $eligibilityLabels, $localized): array {
    $character = trim((string) ($q['character'] ?? ''));
    $isMemberRequest = $character !== '' && ! in_array($character, ['Guild', 'Lonca'], true);
    $kind = $isMemberRequest && $q['category'] === 'main' ? 'character' : $q['category'];
    $kind = isset($kinds[$kind]) ? $kind : 'side';
    $status = isset($statusLabels[$q['status']]) ? $q['status'] : 'active';
    $eligibility = $q['eligibility_key'] ?? $q['eligibility'] ?? 'all_ranks';

    return [
      'id' => $q['id'],
      'title' => $q['title'],
      'description' => $q['description'],
      'category' => $q['category'],
      'kind' => $kind,
      'kind_label' => $kinds[$kind]['label'],
      'kind_class' => $kinds[$kind]['class'],
      'is_member_request' => $isMemberRequest,
      'eligibility' => $eligibility,
      'eligibility_label' => $eligibilityLabels[$eligibility] ?? ($q['eligibility'] ?? $eligibility),
      'character' => $character,
      'character_label' => $localized($character, ['Guild', 'Lonca'], 'Guild'),
      'location' => $q['location'] ?? '',
      'location_label' => $localized($q['location'] ?? null, ['Unknown', 'Bilinmiyor'], 'Unknown'),
      'reward' => $q['reward'] ?? '',
      'reward_label' => $localized($q['reward'] ?? null, ['Standard Reward', 'Standart Ödül'], 'Standard Reward'),
      'status' => $status,
      'status_label' => $statusLabels[$status],
      'status_class' => $statusClasses[$status],
    ];
  })->values();

  $tabs = [
    'all' => ['label' => __('All Notices'), 'count' => $counts['total'], 'seal' => null],
    'main' => ['label' => __('Main Quests'), 'count' => $counts['main'], 'seal' => 'main'],
    'side' => ['label' => __('Side Quests'), 'count' => $counts['side'], 'seal' => 'side'],
    'recurring' => ['label' => __('Recurring Quests'), 'count' => $counts['recurring'], 'seal' => 'recurring'],
    'character' => ['label' => __('Member Requests'), 'count' => $counts['character'], 'seal' => 'character'],
  ];
  $rankInks = ['expert' => '#14612a', 'senior' => '#a84a06', 'member' => '#5a35a8', 'candidate' => '#5b5147', 'clerk' => '#0d6173', 'traveler' => '#3a2f26', 'inactive' => '#9c1620'];

  // Notices hang a little crooked and at uneven heights, always the same way for the same position.
  $tilts = ['-1.1deg', '.7deg', '-.4deg', '1.2deg', '-.8deg', '.4deg', '-1.3deg'];
  $drops = ['0px', '16px', '5px', '10px', '22px'];
@endphp

<div class="medieval-board mb-5" id="medievalBoardElement">
  <span class="board-corner corner-tl" aria-hidden="true"></span>
  <span class="board-corner corner-tr" aria-hidden="true"></span>
  <span class="board-corner corner-bl" aria-hidden="true"></span>
  <span class="board-corner corner-br" aria-hidden="true"></span>

  <header class="medieval-banner qb-paper qb-tear-wide">
    <span class="qb-sheet" aria-hidden="true"></span>
    <h1>{{ __('VALIANT SHADE GUILD QUEST BOARD') }}</h1>
    <hr class="qb-flourish" aria-hidden="true">
  </header>

  <section class="qb-register qb-paper qb-tear-wide" style="--qb-grain: 310px 140px">
    <span class="qb-sheet" aria-hidden="true"></span>
    <span class="qb-nail-wrap" aria-hidden="true"><span class="qb-nail" style="left: 26px"></span><span class="qb-nail" style="left: calc(100% - 26px)"></span></span>

    <dl class="qb-totals">
      <div class="qb-total">
        <dd class="qb-total-number" id="countTotalQuests">{{ $counts['total'] }}</dd>
        <dt>{{ __('Notice Board Quests') }}</dt>
        <dd class="qb-total-note">{{ $counts['active'] }} {{ __('Active') }}, {{ $counts['on_hold'] }} {{ __('On Hold') }}</dd>
      </div>
      <div class="qb-total">
        <dd class="qb-total-number" id="countMainQuests" style="color: var(--qb-red)">{{ $counts['main'] }}</dd>
        <dt>{{ __('Main Quest Decrees') }}</dt>
        <dd class="qb-total-note">{{ __('Guild & Personal Quests') }}</dd>
      </div>
      <div class="qb-total">
        <dd class="qb-total-number" id="countSideQuests" style="color: var(--qb-green)">{{ $counts['side'] }}</dd>
        <dt>{{ __('Side Quests') }}</dt>
        <dd class="qb-total-note">{{ __('Regional Notices & Hunts') }}</dd>
      </div>
      <div class="qb-total">
        <dd class="qb-total-number" id="countRecurringQuests" style="color: var(--qb-blue)">{{ $counts['recurring'] }}</dd>
        <dt>{{ __('Recurring Quests / Patrols') }}</dt>
        <dd class="qb-total-note">{{ __('Dungeon & Highway Patrol') }}</dd>
      </div>
    </dl>
    <hr class="qb-flourish" aria-hidden="true">

    <div class="qb-register-lines">
      <div class="qb-register-line">
        <strong>{{ __('Guild Roster:') }}</strong>
        @foreach($guildInfo['ranks'] as $r)
          <span class="qb-rank" style="--qb-rank: {{ $rankInks[$r['key']] ?? '#45403a' }}" data-guild-roster-rank="{{ $r['key'] }}">{{ __($r['rank']) }}: <span data-guild-roster-count>{{ $r['count'] }}</span></span>
        @endforeach
      </div>
      <div class="qb-register-line">
        <strong>{{ __('Sign Legend:') }}</strong>
        <span class="qb-stamp badge-status-active">{{ __('Green: Active') }}</span>
        <span class="qb-stamp badge-status-completed">{{ __('Red: Completed') }}</span>
        <span class="qb-stamp badge-status-onhold">{{ __('Blue: On Hold') }}</span>
        <span class="qb-stamp badge-status-cancelled">{{ __('Gray: Cancelled') }}</span>
      </div>
    </div>
  </section>

  <div class="qb-toolbar">
    <div class="qb-view-switch" role="group" aria-label="{{ __('Board View') }}">
      <button type="button" class="qb-btn active" id="btnViewParchment" aria-pressed="true"><i class="icon-base ti tabler-pin" aria-hidden="true"></i> {{ __('Board') }}</button>
      <button type="button" class="qb-btn" id="btnViewLedger" aria-pressed="false"><i class="icon-base ti tabler-book" aria-hidden="true"></i> {{ __('Ledger') }}</button>
    </div>
    <p id="questResultsCount" role="status"></p>
    <button type="button" class="qb-btn" data-bs-toggle="modal" data-bs-target="#modalBoardAppearance"><i class="icon-base ti tabler-palette" aria-hidden="true"></i> {{ __('Color Settings') }}</button>
    @if($isAdmin)
      <button type="button" class="qb-btn qb-btn-wax" data-bs-toggle="modal" data-bs-target="#modalPinQuest"><i class="icon-base ti tabler-feather" aria-hidden="true"></i> {{ __('Pin New Quest') }}</button>
    @endif
  </div>

  <ul class="medieval-tabs" id="questCategoryTabs">
    @foreach($tabs as $key => $tab)
      <li>
        <button type="button" class="qb-tag qb-paper qb-tear-tag {{ $loop->even ? 'qb-flip' : '' }} filter-category-btn {{ $loop->first ? 'active' : '' }}" data-category="{{ $key }}" aria-pressed="{{ $loop->first ? 'true' : 'false' }}" style="--qb-grain: {{ $loop->index * 190 }}px {{ $loop->index * 130 }}px">
          <span class="qb-sheet" aria-hidden="true"></span>
          @if($tab['seal'])
            <img src="{{ $boardArt }}/seal-{{ $tab['seal'] }}.webp" alt="" width="38" height="38">
          @endif
          <span>{{ $tab['label'] }}</span>
          <b>{{ $tab['count'] }}</b>
        </button>
      </li>
    @endforeach
  </ul>

  <div class="qb-filters qb-paper qb-tear-wide qb-flip" style="--qb-grain: 520px 610px">
    <span class="qb-sheet" aria-hidden="true"></span>
    <div class="qb-filter-grid">
      <div class="qb-search">
        <i class="icon-base ti tabler-search" aria-hidden="true"></i>
        <input type="search" class="qb-field" id="questSearchInput" placeholder="{{ __('Search quest title, adventurer, or region...') }}" aria-label="{{ __('Search quest title, adventurer, or region...') }}">
      </div>
      <select class="qb-field" id="filterEligibility" aria-label="{{ __('Eligibility') }}">
        <option value="all">{{ __('All Eligibility Levels') }}</option>
        @foreach($eligibilityLabels as $key => $label)
          <option value="{{ $key }}">{{ $label }}</option>
        @endforeach
      </select>
      <select class="qb-field" id="filterStatus" aria-label="{{ __('Status') }}">
        <option value="all">{{ __('All Statuses') }}</option>
        @foreach($statusLabels as $key => $label)
          <option value="{{ $key }}">{{ $label }}</option>
        @endforeach
      </select>
      <button type="button" class="qb-btn qb-btn-ink" id="btnResetFilters"><i class="icon-base ti tabler-rotate" aria-hidden="true"></i> {{ __('Reset Filters') }}</button>
    </div>
  </div>

  <!-- View 1: notices nailed to the board -->
  <div id="viewParchmentContainer">
    <div class="row g-4" id="questCardsGrid">
      @foreach($boardQuests as $q)
        <div class="col-12 col-md-6 col-xxl-4 quest-card-item" data-quest-entry="{{ $q['id'] }}">
          <article class="parchment-card qb-notice qb-paper qb-tear-{{ $loop->index % 3 }} {{ $q['kind_class'] }} {{ in_array($q['status'], ['completed', 'cancelled'], true) ? 'qb-notice-closed' : '' }}"
                   style="--qb-tilt: {{ $tilts[$loop->index % 7] }}; --qb-drop: {{ $drops[$loop->index % 5] }}; --qb-seal-turn: {{ ($loop->index * 47) % 50 - 25 }}deg; --qb-grain: {{ ($loop->index * 137) % 900 }}px {{ ($loop->index * 211) % 900 }}px">
            <span class="qb-sheet" aria-hidden="true"></span>
            <span class="qb-nail-wrap" aria-hidden="true"><span class="qb-nail"></span></span>

            <div class="qb-notice-head">
              <span class="stamp-tag">{{ $q['kind_label'] }}</span>
              @if($isAdmin)
                <div class="dropdown">
                  <button type="button" class="qb-stamp {{ $q['status_class'] }}" data-bs-toggle="dropdown" aria-expanded="false" title="{{ __('Change Status') }}">{{ $q['status_label'] }} <i class="icon-base ti tabler-chevron-down icon-16px" aria-hidden="true"></i></button>
                  <ul class="dropdown-menu dropdown-menu-end qb-status-menu">
                    @foreach(['active' => '#1d7a30', 'on_hold' => '#1d52b0', 'completed' => '#b3151f', 'cancelled' => '#6a645c'] as $status => $dot)
                      <li><button type="button" class="btn-quick-status" data-id="{{ $q['id'] }}" data-status="{{ $status }}"><span class="quest-status-dot" style="--qb-dot: {{ $dot }}" aria-hidden="true"></span> {{ $statusLabels[$status] }}</button></li>
                    @endforeach
                  </ul>
                </div>
              @else
                <span class="qb-stamp {{ $q['status_class'] }}">{{ $q['status_label'] }}</span>
              @endif
            </div>

            <h2 class="quest-title">{{ $q['title'] }}</h2>
            @if($q['is_member_request'])
              <span class="badge-member-tag">{{ $q['character_label'] }}</span>
            @endif
            <p class="quest-desc">{{ $q['description'] }}</p>
            <hr class="qb-flourish" aria-hidden="true">

            <div class="parchment-meta">
              <dl class="qb-terms">
                <div><dt class="meta-label">{{ __('Eligibility:') }}</dt> <dd class="badge-eligibility">{{ $q['eligibility_label'] }}</dd></div>
                <div><dt class="meta-label">{{ __('Party:') }}</dt> <dd class="badge-meta-character">{{ $q['character_label'] }}</dd></div>
                <div><dt class="meta-label">{{ __('Location:') }}</dt> <dd class="badge-meta-location">{{ $q['location_label'] }}</dd></div>
                <div><dt class="meta-label">{{ __('Reward:') }}</dt> <dd class="badge-meta-reward">{{ $q['reward_label'] }}</dd></div>
              </dl>
              <div class="qb-seal" aria-hidden="true"><img src="{{ $boardArt }}/seal-{{ $q['kind'] }}.webp" alt="" width="88" height="88" loading="lazy"></div>
            </div>

            <div class="quest-card-footer">
              <button type="button" class="qb-btn qb-btn-ink btn-inspect-quest" data-id="{{ $q['id'] }}"><i class="icon-base ti tabler-eye" aria-hidden="true"></i> {{ __('Inspect') }}</button>
              @if($isAdmin)
                <div class="quest-card-actions">
                  <button type="button" class="qb-icon btn-edit-quest" data-id="{{ $q['id'] }}" title="{{ __('Edit') }}" aria-label="{{ __('Edit') }}"><i class="icon-base ti tabler-pencil" aria-hidden="true"></i></button>
                  <button type="button" class="qb-icon qb-icon-danger btn-delete-quest" data-id="{{ $q['id'] }}" title="{{ __('Remove from Board') }}" aria-label="{{ __('Remove from Board') }}"><i class="icon-base ti tabler-trash" aria-hidden="true"></i></button>
                </div>
              @endif
            </div>
          </article>
        </div>
      @endforeach
    </div>
  </div>

  <!-- View 2: the clerk's ledger -->
  <div id="viewLedgerContainer" hidden>
    <div class="ledger-table qb-paper qb-tear-wide" style="--qb-grain: 90px 430px">
      <span class="qb-sheet" aria-hidden="true"></span>
      <div class="qb-ledger-scroll">
        <table>
          <thead>
            <tr>
              <th scope="col">#</th>
              <th scope="col">{{ __('Quest Decree') }}</th>
              <th scope="col">{{ __('Category') }}</th>
              <th scope="col">{{ __('Eligible Rank') }}</th>
              <th scope="col">{{ __('Adventurer / Party') }}</th>
              <th scope="col">{{ __('Region / Location') }}</th>
              <th scope="col">{{ __('Reward') }}</th>
              <th scope="col">{{ __('Status') }}</th>
              <th scope="col"><span class="visually-hidden">{{ __('Inspect') }}</span></th>
            </tr>
          </thead>
          <tbody id="ledgerTableBody">
            @foreach($boardQuests as $q)
              <tr class="ledger-row" data-quest-entry="{{ $q['id'] }}">
                <td>{{ $loop->iteration }}</td>
                <td class="qb-ledger-title">{{ $q['title'] }}</td>
                <td class="{{ $q['kind_class'] }}"><span class="stamp-tag">{{ $q['kind_label'] }}</span></td>
                <td>{{ $q['eligibility_label'] }}</td>
                <td>{{ $q['character_label'] }}</td>
                <td>{{ $q['location_label'] }}</td>
                <td>{{ $q['reward_label'] }}</td>
                <td><span class="qb-stamp {{ $q['status_class'] }}">{{ $q['status_label'] }}</span></td>
                <td>
                  <div class="d-flex justify-content-end">
                    <button type="button" class="qb-icon btn-inspect-quest" data-id="{{ $q['id'] }}" title="{{ __('Inspect') }}" aria-label="{{ __('Inspect') }}"><i class="icon-base ti tabler-eye" aria-hidden="true"></i></button>
                    @if($isAdmin)
                      <button type="button" class="qb-icon btn-edit-quest" data-id="{{ $q['id'] }}" title="{{ __('Edit') }}" aria-label="{{ __('Edit') }}"><i class="icon-base ti tabler-pencil" aria-hidden="true"></i></button>
                      <button type="button" class="qb-icon qb-icon-danger btn-delete-quest" data-id="{{ $q['id'] }}" title="{{ __('Remove from Board') }}" aria-label="{{ __('Remove from Board') }}"><i class="icon-base ti tabler-trash" aria-hidden="true"></i></button>
                    @endif
                  </div>
                </td>
              </tr>
            @endforeach
          </tbody>
        </table>
      </div>
    </div>
  </div>

  <div class="qb-empty qb-paper qb-tear-2" id="questEmptyNotice" hidden>
    <span class="qb-sheet" aria-hidden="true"></span>
    <span class="qb-nail-wrap" aria-hidden="true"><span class="qb-nail"></span></span>
    <h2>{{ __('No Decrees Found Matching These Criteria') }}</h2>
    <p>{{ __('Reset filters to view all guild quest notices.') }}</p>
  </div>
</div>

<!-- Window: parchment and ink colours -->
<div class="modal fade qb-modal" id="modalBoardAppearance" tabindex="-1" aria-labelledby="boardAppearanceTitle" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content qb-paper qb-tear-1">
      <span class="qb-sheet" aria-hidden="true"></span>
      <span class="qb-roller" aria-hidden="true"></span>
      <div class="qb-scroll-body">
        <div class="qb-scroll-head">
          <h2 class="modal-title" id="boardAppearanceTitle">{{ __('Parchment & Font Color Settings') }}</h2>
          <button type="button" class="qb-icon" data-bs-dismiss="modal" aria-label="{{ __('Close') }}"><i class="icon-base ti tabler-x" aria-hidden="true"></i></button>
        </div>

        <h3>{{ __('Parchment Themes:') }}</h3>
        <div class="qb-presets">
          <button type="button" class="preset-card" data-theme="classic" style="background-color: #ecd9ae; color: #2b1a0c"><strong>{{ __('Classic Parchment') }}</strong>{{ __('Warm Antique Tones') }}</button>
          <button type="button" class="preset-card" data-theme="ivory" style="background-color: #fffaf0; color: #1c130b"><strong>{{ __('Light Ivory') }}</strong>{{ __('High Contrast & Crisp') }}</button>
          <button type="button" class="preset-card" data-theme="papyrus" style="background-color: #e3c27e; color: #22130a"><strong>{{ __('Ancient Papyrus') }}</strong>{{ __('Golden Desert Scroll') }}</button>
          <button type="button" class="preset-card" data-theme="dark" style="background-color: #4a3320; color: #fbeccb"><strong>{{ __('Dark Dungeon') }}</strong>{{ __('Night Leather Scroll') }}</button>
        </div>

        <h3>{{ __('Custom Color Pickers:') }}</h3>
        <div class="qb-color-row">
          <div>
            <label for="inputCustomBg">{{ __('Parchment Background Color') }}</label>
            <p class="qb-hint">{{ __('Background of the quest parchment') }}</p>
          </div>
          <input type="color" id="inputCustomBg" value="#ecd9ae">
        </div>
        <div class="qb-color-row">
          <div>
            <label for="inputCustomText">{{ __('Heading and Text Color') }}</label>
            <p class="qb-hint">{{ __('Quest titles and lore descriptions') }}</p>
          </div>
          <input type="color" id="inputCustomText" value="#2b1a0c">
        </div>
        <div class="qb-color-row">
          <div>
            <label for="inputCustomUygunluk">{{ __('Label Color') }}</label>
            <p class="qb-hint">{{ __('Words such as Eligibility, Location and Reward') }}</p>
          </div>
          <input type="color" id="inputCustomUygunluk" value="#86130f">
        </div>

        <div class="qb-scroll-foot">
          <button type="button" class="qb-btn qb-btn-ink qb-push" id="btnResetToDefaults"><i class="icon-base ti tabler-rotate" aria-hidden="true"></i> {{ __('Reset to Defaults') }}</button>
          <button type="button" class="qb-btn qb-btn-wax" data-bs-dismiss="modal">{{ __('Keep Settings') }}</button>
        </div>
      </div>
      <span class="qb-roller" aria-hidden="true"></span>
    </div>
  </div>
</div>

<!-- Window: read one quest -->
<div class="modal fade qb-modal" id="modalInspectQuest" tabindex="-1" aria-labelledby="inspectQuestTitle" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content qb-paper qb-tear-2" id="inspectQuestSheet">
      <span class="qb-sheet" aria-hidden="true"></span>
      <span class="qb-roller" aria-hidden="true"></span>
      <div class="qb-scroll-body">
        <div class="qb-notice-head">
          <span class="stamp-tag" id="inspectQuestCategory"></span>
          <span class="qb-stamp" id="inspectQuestStatus"></span>
        </div>
        <div class="qb-scroll-head">
          <h2 class="modal-title" id="inspectQuestTitle">{{ __('Quest Decree') }}</h2>
          <button type="button" class="qb-icon" data-bs-dismiss="modal" aria-label="{{ __('Close') }}"><i class="icon-base ti tabler-x" aria-hidden="true"></i></button>
        </div>
        <p class="quest-desc" id="inspectQuestDesc"></p>
        <hr class="qb-flourish" aria-hidden="true">
        <div class="parchment-meta">
          <dl class="qb-terms">
            <div><dt class="uygunluk-title">{{ __('Eligibility:') }}</dt> <dd id="inspectQuestEligibility"></dd></div>
            <div><dt class="uygunluk-title">{{ __('Assigned Adventurer:') }}</dt> <dd id="inspectQuestCharacter"></dd></div>
            <div><dt class="uygunluk-title">{{ __('Region / Location:') }}</dt> <dd id="inspectQuestLocation"></dd></div>
            <div><dt class="uygunluk-title">{{ __('Quest Reward:') }}</dt> <dd id="inspectQuestReward"></dd></div>
          </dl>
          <div class="qb-seal" aria-hidden="true"><img src="{{ $boardArt }}/seal-main.webp" alt="" width="88" height="88" id="inspectQuestSeal"></div>
        </div>
        <div class="qb-scroll-foot">
          <button type="button" class="qb-btn qb-btn-wax" id="inspectBtnClaim"><i class="icon-base ti tabler-signature" aria-hidden="true"></i> {{ __('Claim Quest') }}</button>
        </div>
      </div>
      <span class="qb-roller" aria-hidden="true"></span>
    </div>
  </div>
</div>

@if($isAdmin)
  <!-- Windows: write a new quest, change a quest -->
  @foreach(['Pin' => 'input', 'Edit' => 'edit'] as $form => $prefix)
    <div class="modal fade qb-modal" id="modal{{ $form }}Quest" tabindex="-1" aria-labelledby="{{ $prefix }}QuestHeading" aria-hidden="true">
      <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content qb-paper qb-tear-{{ $loop->index }}">
          <span class="qb-sheet" aria-hidden="true"></span>
          <span class="qb-roller" aria-hidden="true"></span>
          <form class="qb-scroll-body" id="form{{ $form }}Quest">
            <div class="qb-scroll-head">
              <h2 class="modal-title" id="{{ $prefix }}QuestHeading">{{ $form === 'Pin' ? __('Pin New Quest Notice to Board') : __('Edit Quest Decree') }}</h2>
              <button type="button" class="qb-icon" data-bs-dismiss="modal" aria-label="{{ __('Close') }}"><i class="icon-base ti tabler-x" aria-hidden="true"></i></button>
            </div>
            <div class="qb-form-grid">
              <div class="qb-span">
                <label for="{{ $prefix }}QuestTitle">{{ __('Quest Title') }}</label>
                <input type="text" class="qb-field" id="{{ $prefix }}QuestTitle" maxlength="255" required placeholder="{{ __('e.g., Mountain Dragon Lair Cleansing') }}">
              </div>
              <div>
                <label for="{{ $prefix }}QuestCategory">{{ __('Category') }}</label>
                <select class="qb-field" id="{{ $prefix }}QuestCategory" required>
                  @foreach($kinds as $key => $kind)
                    <option value="{{ $key }}">{{ $kind['label'] }}</option>
                  @endforeach
                </select>
              </div>
              <div>
                <label for="{{ $prefix }}QuestEligibility">{{ __('Eligibility') }}</label>
                <select class="qb-field" id="{{ $prefix }}QuestEligibility" required>
                  @foreach($eligibilityLabels as $key => $label)
                    <option value="{{ $key }}">{{ $label }}</option>
                  @endforeach
                </select>
              </div>
              <div @class(['qb-span' => $form === 'Pin'])>
                <label for="{{ $prefix }}QuestCharacter">{{ __('Assigned Adventurer') }}</label>
                <input type="text" class="qb-field" id="{{ $prefix }}QuestCharacter" maxlength="100" value="{{ __('Guild') }}" placeholder="{{ __('Guild or Character Name') }}">
              </div>
              @if($form === 'Edit')
                <div>
                  <label for="editQuestStatus">{{ __('Status') }}</label>
                  <select class="qb-field" id="editQuestStatus" required>
                    @foreach($statusLabels as $key => $label)
                      <option value="{{ $key }}">{{ $label }}</option>
                    @endforeach
                  </select>
                </div>
              @endif
              <div>
                <label for="{{ $prefix }}QuestLocation">{{ __('Location / Region') }}</label>
                <input type="text" class="qb-field" id="{{ $prefix }}QuestLocation" maxlength="255" placeholder="{{ __('e.g., Northern Mist Mountains') }}">
              </div>
              <div>
                <label for="{{ $prefix }}QuestReward">{{ __('Reward') }}</label>
                <input type="text" class="qb-field" id="{{ $prefix }}QuestReward" maxlength="255" placeholder="{{ __('e.g., 10,000 XP & 500 SP') }}">
              </div>
              <div class="qb-span">
                <label for="{{ $prefix }}QuestDesc">{{ __('Quest Notice & Details') }}</label>
                <textarea class="qb-field" id="{{ $prefix }}QuestDesc" rows="4" maxlength="4000" required placeholder="{{ __('Quest objectives, hazards, and expectations from adventurers...') }}"></textarea>
              </div>
            </div>
            <div class="qb-scroll-foot">
              <button type="button" class="qb-btn qb-btn-ink" data-bs-dismiss="modal">{{ __('Cancel') }}</button>
              <button type="submit" class="qb-btn qb-btn-wax">{{ $form === 'Pin' ? __('Seal & Pin to Board') : __('Save Changes') }}</button>
            </div>
          </form>
          <span class="qb-roller" aria-hidden="true"></span>
        </div>
      </div>
    </div>
  @endforeach
@endif
@endsection

@section('page-script')
@php
  $boardText = [
    'results' => __(':shown of :total notices'),
    'claimedTitle' => __('Quest Claimed!'),
    'claimedText' => __('You applied to the guild clerk to claim this quest.'),
    'cancel' => __('Cancel'),
    'statusChanged' => __('Status Updated!'),
    'updated' => __('Decree Updated!'),
    'pinned' => __('Notice Pinned!'),
    'removeTitle' => __('Remove this decree?'),
    'removeText' => __('The decree ":title" will be torn off the board for good.'),
    'removeYes' => __('Yes, remove it'),
    'removed' => __('Decree Removed!'),
    'error' => __('Error!'),
    'offline' => __('Could not reach the server.'),
    'guild' => __('Guild'),
  ];
  $boardUrls = [
    'base' => url('/valiant-shade/pages/quest-board'),
    'guildInfo' => route('valiant-shade.pages-quest-board.guild-info'),
    'art' => $boardArt,
  ];
@endphp
<script>
document.addEventListener('DOMContentLoaded', () => {
  const quests = new Map(@json($boardQuests).map(quest => [String(quest.id), quest]));
  const text = @json($boardText);
  const urls = @json($boardUrls);
  const csrf = @json(csrf_token());
  const $ = id => document.getElementById(id);
  const fill = (message, values) => message.replace(/:(\w+)/g, (match, key) => values[key] ?? match);
  const openWindow = id => bootstrap.Modal.getOrCreateInstance($(id)).show();

  // ---------- Requests ----------
  async function send(url, method, body) {
    try {
      const response = await fetch(url, {
        method,
        headers: { 'X-CSRF-TOKEN': csrf, 'Content-Type': 'application/json', 'Accept': 'application/json' },
        body: body ? JSON.stringify(body) : undefined
      });
      return await response.json();
    } catch (error) {
      return { success: false, message: text.offline };
    }
  }
  const fail = message => Swal.fire({ icon: 'error', title: text.error, text: message });
  function finish(data, title) {
    if (!data.success) return fail(data.message);
    return Swal.fire({ icon: 'success', title, text: data.message, timer: 1600, showConfirmButton: false }).then(() => location.reload());
  }
  async function submitForm(form, request, title) {
    const button = form.querySelector('[type="submit"]');
    button.disabled = true;
    const data = await request();
    button.disabled = false;
    return finish(data, title);
  }

  // ---------- Roster totals stay current while the board is open ----------
  window.setInterval(async () => {
    if (document.hidden) return;
    try {
      const response = await fetch(urls.guildInfo, { headers: { 'Accept': 'application/json' }, cache: 'no-store', credentials: 'same-origin' });
      if (!response.ok) return;
      const payload = await response.json();
      (payload?.guild_info?.ranks || []).forEach(rank => {
        const count = document.querySelector(`[data-guild-roster-rank="${rank.key}"] [data-guild-roster-count]`);
        if (count) count.textContent = Number(rank.count).toLocaleString();
      });
    } catch (error) {
      // Keep the last totals visible while offline.
    }
  }, 30000);

  // ---------- Parchment and ink colours ----------
  const STORAGE_KEY = 'valiant_questboard_parchment';
  const THEMES = {
    classic: { bg: '#ecd9ae', text: '#2b1a0c', desc: '#3d2815', label: '#86130f' },
    ivory: { bg: '#fffaf0', text: '#1c130b', desc: '#2e2116', label: '#86130f' },
    papyrus: { bg: '#e3c27e', text: '#22130a', desc: '#33200f', label: '#750d0a' },
    dark: { bg: '#4a3320', text: '#fbeccb', desc: '#ecd8ae', label: '#ffc15c' }
  };
  const pickers = { bg: $('inputCustomBg'), text: $('inputCustomText'), label: $('inputCustomUygunluk') };

  function paint(colors, themeName = null) {
    const root = document.documentElement;
    root.style.setProperty('--parchment-bg', colors.bg);
    root.style.setProperty('--parchment-text', colors.text);
    root.style.setProperty('--parchment-desc', colors.desc);
    root.style.setProperty('--uygunluk-label-color', colors.label);
    const [r, g, b] = [1, 3, 5].map(start => parseInt(colors.bg.slice(start, start + 2), 16));
    root.dataset.parchmentTone = r * .3 + g * .59 + b * .11 < 120 ? 'dark' : 'light';
    Object.entries(pickers).forEach(([key, input]) => { input.value = colors[key]; });
    document.querySelectorAll('.preset-card').forEach(card => {
      card.classList.toggle('active', card.dataset.theme === themeName);
      card.setAttribute('aria-pressed', String(card.dataset.theme === themeName));
    });
  }
  function remember(value) {
    try { localStorage.setItem(STORAGE_KEY, JSON.stringify(value)); } catch (error) { /* Storage may be blocked. */ }
  }
  function savedColors() {
    const isHex = value => /^#[0-9a-f]{6}$/i.test(value || '');
    const valid = value => value && THEMES[value.theme] ? value : (value && [value.bg, value.text, value.desc, value.label].every(isHex) ? value : null);
    try {
      const current = valid(JSON.parse(localStorage.getItem(STORAGE_KEY)));
      if (current) return current;
      // Choices made before the parchment redesign: the old ready-made themes map to the new ones.
      const old = JSON.parse(localStorage.getItem('valiant_questboard_colors'));
      if (!old) return null;
      const oldTheme = { '#fbf5e6': 'classic', '#ffffff': 'ivory', '#f4e8c1': 'papyrus', '#24190e': 'dark' }[old.bg];
      return valid(oldTheme ? { theme: oldTheme } : { bg: old.bg, text: old.text, desc: old.desc, label: old.uygunluk });
    } catch (error) {
      return null;
    }
  }
  function useTheme(name) {
    paint(THEMES[name], name);
    remember({ theme: name });
  }
  const saved = savedColors() || { theme: 'classic' };
  saved.theme ? paint(THEMES[saved.theme], saved.theme) : paint(saved);

  document.querySelectorAll('.preset-card').forEach(card => card.addEventListener('click', () => useTheme(card.dataset.theme)));
  $('btnResetToDefaults').addEventListener('click', () => useTheme('classic'));
  Object.values(pickers).forEach(input => input.addEventListener('input', () => {
    const colors = { bg: pickers.bg.value, text: pickers.text.value, desc: pickers.text.value, label: pickers.label.value };
    paint(colors);
    remember(colors);
  }));

  // ---------- Filters ----------
  // Accent-free search, so "isik" finds "Işık".
  const plain = value => String(value || '').toLocaleLowerCase('tr').normalize('NFD').replace(/[̀-ͯ]/g, '').replace(/ı/g, 'i');
  quests.forEach(quest => {
    quest.haystack = plain([quest.title, quest.character_label, quest.location_label, quest.eligibility_label, quest.description].join(' '));
  });
  const tabs = [...document.querySelectorAll('.filter-category-btn')];
  const search = $('questSearchInput');
  const eligibility = $('filterEligibility');
  const status = $('filterStatus');
  let category = 'all';

  function applyFilters() {
    const term = plain(search.value.trim());
    const matches = quest =>
      (category === 'all' || (category === 'character' ? quest.is_member_request : quest.category === category))
      && (eligibility.value === 'all' || quest.eligibility === eligibility.value)
      && (status.value === 'all' || quest.status === status.value)
      && (!term || quest.haystack.includes(term));
    const shown = new Set([...quests].filter(([, quest]) => matches(quest)).map(([id]) => id));
    document.querySelectorAll('[data-quest-entry]').forEach(entry => entry.classList.toggle('d-none', !shown.has(entry.dataset.questEntry)));
    tabs.forEach(tab => {
      const active = tab.dataset.category === category;
      tab.classList.toggle('active', active);
      tab.setAttribute('aria-pressed', String(active));
    });
    $('questResultsCount').textContent = fill(text.results, { shown: shown.size, total: quests.size });
    $('questEmptyNotice').hidden = shown.size > 0;
    showView();
  }
  tabs.forEach(tab => tab.addEventListener('click', () => { category = tab.dataset.category; applyFilters(); }));
  search.addEventListener('input', applyFilters);
  eligibility.addEventListener('change', applyFilters);
  status.addEventListener('change', applyFilters);
  $('btnResetFilters').addEventListener('click', () => {
    category = 'all';
    search.value = '';
    eligibility.value = status.value = 'all';
    applyFilters();
  });

  // ---------- Board or ledger ----------
  const views = { board: [$('btnViewParchment'), $('viewParchmentContainer')], ledger: [$('btnViewLedger'), $('viewLedgerContainer')] };
  let view = 'board';
  function showView() {
    Object.entries(views).forEach(([name, [button, panel]]) => {
      button.classList.toggle('active', name === view);
      button.setAttribute('aria-pressed', String(name === view));
      panel.hidden = name !== view || !$('questEmptyNotice').hidden;
    });
  }
  Object.entries(views).forEach(([name, [button]]) => button.addEventListener('click', () => { view = name; showView(); }));
  applyFilters();

  // ---------- Quest actions ----------
  function inspect(quest) {
    $('inspectQuestSheet').className = 'modal-content qb-paper qb-tear-2 ' + quest.kind_class;
    $('inspectQuestSeal').src = `${urls.art}/seal-${quest.kind}.webp`;
    $('inspectQuestStatus').className = 'qb-stamp ' + quest.status_class;
    Object.entries({
      Title: quest.title, Category: quest.kind_label, Status: quest.status_label, Desc: quest.description,
      Eligibility: quest.eligibility_label, Character: quest.character_label, Location: quest.location_label, Reward: quest.reward_label
    }).forEach(([field, value]) => { $('inspectQuest' + field).textContent = value; });
    openWindow('modalInspectQuest');
  }
  $('inspectBtnClaim').addEventListener('click', () => Swal.fire({ icon: 'success', title: text.claimedTitle, text: text.claimedText }));

  async function remove(quest) {
    const answer = await Swal.fire({
      title: text.removeTitle, text: fill(text.removeText, { title: quest.title }), icon: 'warning',
      showCancelButton: true, confirmButtonText: text.removeYes, cancelButtonText: text.cancel
    });
    if (answer.isConfirmed) finish(await send(`${urls.base}/${quest.id}`, 'DELETE'), text.removed);
  }

  const FIELDS = { title: 'Title', category: 'Category', eligibility: 'Eligibility', character: 'Character', location: 'Location', reward: 'Reward', description: 'Desc' };
  let edited = null;
  function edit(quest) {
    edited = quest;
    Object.entries(FIELDS).forEach(([key, field]) => { $('editQuest' + field).value = quest[key]; });
    $('editQuestStatus').value = quest.status;
    openWindow('modalEditQuest');
  }
  const readForm = prefix => Object.fromEntries(Object.entries(FIELDS).map(([key, field]) => [key, $(prefix + 'Quest' + field).value]));

  const actions = { 'btn-inspect-quest': inspect, 'btn-edit-quest': edit, 'btn-delete-quest': remove };
  $('medievalBoardElement').addEventListener('click', async event => {
    const button = event.target.closest('button[data-id]');
    const quest = button && quests.get(button.dataset.id);
    if (!quest) return;
    if (button.classList.contains('btn-quick-status')) {
      finish(await send(`${urls.base}/${quest.id}/status`, 'POST', { status: button.dataset.status }), text.statusChanged);
      return;
    }
    const name = Object.keys(actions).find(key => button.classList.contains(key));
    if (name) actions[name](quest);
  });

  $('formPinQuest')?.addEventListener('submit', event => {
    event.preventDefault();
    const body = readForm('input');
    body.character = body.character || text.guild;
    submitForm(event.target, () => send(urls.base, 'POST', body), text.pinned);
  });
  $('formEditQuest')?.addEventListener('submit', event => {
    event.preventDefault();
    const body = { ...readForm('edit'), status: $('editQuestStatus').value };
    submitForm(event.target, () => send(`${urls.base}/${edited.id}`, 'PUT', body), text.updated);
  });
});
</script>
@endsection
