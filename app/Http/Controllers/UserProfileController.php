<?php


namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use App\Models\User;

class UserProfileController extends Controller
{
    public function index()
    {
        $user = Auth::user();
        return view('user-profile', compact('user'));
    }

    public function update(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'name' => 'required|string|max:255',
            'email' => 'required|email|unique:users,email,' . Auth::id() . ',user_id',
            'phone' => 'required|string|max:20|unique:users,phone,' . Auth::id() . ',user_id',
            'country' => ['required', 'string', \Illuminate\Validation\Rule::in([...\App\Services\SeaRoute::countries(), Auth::user()->country])],
            // The e-mail is the login name: a hijacked session must not be able to change it
            'current_password' => [Rule::requiredIf($request->email !== Auth::user()->email), 'nullable', 'string'],
        ]);

        $validator->after(function ($validator) use ($request) {
            if ($request->email !== Auth::user()->email && !Hash::check((string) $request->current_password, Auth::user()->password)) {
                $validator->errors()->add('current_password', 'Enter your current password to change your email.');
            }
        });

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => $validator->errors()->first(),
                'errors' => $validator->errors()
            ], 422);
        }

        try {
            $user = Auth::user();
            $user->update([
                'name' => $request->name,
                'email' => $request->email,
                'phone' => $request->phone,
                'country' => $request->country,
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Profile updated successfully',
                'user' => $user
            ]);
        } catch (\Exception $e) {
            report($e);

            return response()->json([
                'success' => false,
                'message' => 'Failed to update profile. Please try again.'
            ], 500);
        }
    }

    // Tambah method untuk upload foto profil
    public function uploadProfilePicture(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'profile_picture' => 'required|image|mimes:jpeg,png,jpg,gif,webp|max:5120'
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => $validator->errors()->first(),
                'errors' => $validator->errors()
            ], 422);
        }

        try {
            $user = Auth::user();
            
            if ($request->hasFile('profile_picture')) {
                $uploads = app(\App\Services\Uploads::class);
                $image = $request->file('profile_picture');
                $path = $uploads->store(
                    $image,
                    'profiles',
                    'profile_' . $user->user_id . '_' . time() . '_' . \Illuminate\Support\Str::random(6) . '.' . $image->extension(),
                    \App\Services\ImageOptimizer::PROFILE_MAX_SIDE
                );

                $old = $user->profile_picture;
                $user->update(['profile_picture' => $path]);
                $uploads->delete($old);

                return response()->json([
                    'success' => true,
                    'message' => 'Profile picture updated successfully',
                    'profile_picture_url' => asset($path)
                ]);
            }

            return response()->json([
                'success' => false,
                'message' => 'No image file uploaded'
            ], 400);

        } catch (\Exception $e) {
            report($e);

            return response()->json([
                'success' => false,
                'message' => 'Failed to upload profile picture. Please try again.'
            ], 500);
        }
    }

    public function destroy(Request $request)
    {
        $user = Auth::user();

        if (!Hash::check((string) $request->current_password, $user->password)) {
            return response()->json(['success' => false, 'message' => 'The password is not correct.'], 422);
        }

        if ($user->isLastAdmin()) {
            return response()->json(['success' => false, 'message' => 'The last admin account cannot be deleted.'], 422);
        }

        try {
            $user->closeAccount();

            // Website session; the mobile app uses tokens
            if ($request->hasSession()) {
                Auth::guard('web')->logout();
                $request->session()->invalidate();
                $request->session()->regenerateToken();
            }

            return response()->json([
                'success' => true,
                'message' => 'Account deleted successfully'
            ]);
        } catch (\Exception $e) {
            report($e);

            return response()->json([
                'success' => false,
                'message' => 'Failed to delete account. Please try again.'
            ], 500);
        }
    }
}