{{-- Which of the member's own characters the request is for. --}}
<div class="mb-3">
  <label class="form-label" for="{{ $selectId }}">{{ __('Character') }}</label>
  @if($characters->isEmpty())
    <input type="hidden" name="character_id" value="">
    <div class="form-text mt-0">{{ __('You have no active character; the request is sent with your user name.') }}</div>
  @else
    <select name="character_id" id="{{ $selectId }}" class="form-select">
      @foreach($characters as $character)
        <option value="{{ $character->id }}" @selected($character->id === $defaultCharacterId)>{{ $character->name }}</option>
      @endforeach
      <option value="">{{ __('No character') }}</option>
    </select>
  @endif
</div>
