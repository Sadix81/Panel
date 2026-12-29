<?php

namespace Modules\Slider\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\Auth;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Slider\Http\Requests\CreateSliderRequest;
use Modules\Slider\Http\Requests\UpdateSliderRequest;
use Modules\Slider\Models\Slider;
use Modules\Slider\Repository\SliderRepository;
use Modules\Slider\Transformers\IndexSliderResource;
use Modules\Slider\Transformers\ShowSliderResource;

class SliderController extends Controller
{
    private $sliderRepo;

    public function __construct(SliderRepository $sliderRepository)
    {
        $this->sliderRepo = $sliderRepository;
    }

    public function index()
    {
        $user = Auth::user();
        if (! $user) {
            return response()->json(['message' => __('messages.user.Inaccessibility')], 401);
        }

        return IndexSliderResource::collection($this->sliderRepo->index());
    }

    public function store(CreateSliderRequest $request)
    {
        $user = Auth::user();

        if (! $user) {
            return response()->json(['message' => __('messages.user.Inaccessibility')], 401);
        }

        $error = $this->sliderRepo->store($request);
        if ($error === null) {
            return response()->json(['message' => __('messages.slider.create.success')], 200);
        } else {

            return response()->json(['message' => __('messages.slider.create.failed')], 500);
        }
    }

    public function homepage(): array
    {
        return ['selected' => Slider::onHomepage()->pluck('id'), 'sliders' => IndexSliderResource::collection(Slider::latest('id')->get())];
    }

    public function selectHomepage(Request $request): array
    {
        $ids = $request->validate(['slider_ids' => 'present|array|list|max:4', 'slider_ids.*' => 'required|integer|distinct'])['slider_ids'];
        $this->arrange($ids);

        return ['message' => 'اسلایدر صفحهٔ اصلی ذخیره شد.'];
    }

    public function uploadHomepage(Request $request): array
    {
        $values = $request->validate([
            'positions' => 'required|array|list|size:4', 'positions.*' => 'nullable|integer|min:1',
            'photos' => 'sometimes|array:0,1,2,3|max:4',
            'photos.*' => 'image|mimes:jpeg,jpg,png,webp|max:2048',
        ], ['photos.*.max' => 'حجم هر تصویر باید حداکثر ۲ مگابایت باشد.',
            'photos.*.mimes' => 'فقط تصویر JPG، PNG یا WebP قابل انتخاب است.']);
        $paths = [];
        try {
            DB::transaction(function () use ($values, &$paths) {
                $positions = $values['positions'];
                foreach ($values['photos'] ?? [] as $slot => $image) {
                    $name = $image->hashName();
                    $path = 'images/sliders/'.$name;
                    $attributes = ['slider_image_url' => $path, 'slider_image_size' => $image->getSize(),
                        'slider_image_type' => $image->getMimeType()];
                    $image->move(public_path('images/sliders'), $name);
                    $paths[] = $path;
                    $positions[$slot] = Slider::create($attributes)->id;
                }
                $ids = array_values(array_filter($positions));
                if (count($ids) !== count(array_unique($ids))) {
                    throw ValidationException::withMessages(['photos' => 'تصویر تکراری انتخاب نکنید.']);
                }
                $this->arrange($ids);
            });
        } catch (\Throwable $e) {
            foreach ($paths as $path) {
                \Illuminate\Support\Facades\File::delete(public_path($path));
            }
            throw $e;
        }

        return [...$this->homepage(), 'message' => 'تصاویر صفحهٔ اصلی ذخیره شدند.'];
    }

    private function arrange(array $ids): void
    {
        DB::transaction(function () use ($ids) {
            $available = Slider::orderBy('id')->lockForUpdate()->get(['id', 'slider_image_url'])->whereNotNull('slider_image_url')->keyBy('id');
            foreach ($ids as $id) {
                if (! $available->has($id)) {
                    throw ValidationException::withMessages(['slider_ids' => 'یکی از تصاویر انتخابی دیگر در دسترس نیست.']);
                }
            }
            Slider::whereNotNull('homepage_position')->update(['homepage_position' => null]);
            foreach ($ids as $index => $id) {
                Slider::whereKey($id)->update(['homepage_position' => $index + 1]);
            }
        }, 3);

    }

    public function show(Slider $slider)
    {
        $user = Auth::user();
        if (! $user) {
            return response()->json(['message' => __('messages.user.Inaccessibility')], 401);
        }

        return new ShowSliderResource($slider);
    }

    public function update(Slider $slider, UpdateSliderRequest $request)
    {
        $user = Auth::user();

        if (! $user) {
            return response()->json(['message' => __('messages.user.Inaccessibility')], 401);
        }

        $error = $this->sliderRepo->update($slider, $request);
        if ($error === null) {
            return response()->json(['message' => __('messages.slider.update.success')], 200);
        } else {

            return response()->json(['message' => __('messages.slider.update.failed')], 500);
        }
    }

    public function destroy($slider)
    {
        $user = Auth::user();

        if (! $user) {
            return response()->json(['message' => __('messages.user.Inaccessibility')], 401);
        }

        $error = $this->sliderRepo->delete($slider);

        if ($error === null) {
            return response()->json(['message' => __('messages.slider.delete.success')], 200);
        } else {
            return response()->json(['message' => __('messages.slider.delete.failed')], 500);
        }
    }
}
