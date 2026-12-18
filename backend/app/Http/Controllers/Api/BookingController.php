<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\Room;
use Illuminate\Http\Request;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class BookingController extends Controller
{
    public function index(Request $request)
    {
        $query = Booking::query()
            ->select([
                'id',
                'room_id',
                'user_id',
                'start_date',
                'end_date',
                'status',
                'total_price',
                'notes',
                'created_at',
            ])
            ->with([
                'room:id,title',
                'user:id,name',
            ]);

        // Admin can see all bookings
        if (!$request->user()->isAdmin()) {
            // Saler can see bookings for their rooms
            if ($request->user()->isSaler()) {
                $query->whereHas('room', function ($q) use ($request) {
                    $q->where('owner_id', $request->user()->id);
                });
            } else {
                // Regular user can only see their own bookings
                $query->where('user_id', $request->user()->id);
            }
        }

        $perPage = (int) $request->input('per_page', 15);
        if ($perPage < 1) {
            $perPage = 15;
        }
        if ($perPage > 50) {
            $perPage = 50;
        }

        $bookings = $query->latest()->paginate($perPage);

        return response()->json($bookings);
    }

    public function store(Request $request)
    {
        $request->validate([
            'room_id' => 'required|exists:rooms,id',
            'start_date' => 'required|date|after_or_equal:today',
            'end_date' => 'nullable|date|after:start_date',
            'rental_months' => 'nullable|integer|min:1|max:120',
            'notes' => 'nullable|string',
        ]);

        $room = Room::findOrFail($request->room_id);

        // Check if room is available
        if ($room->status !== 'available') {
            return response()->json(['message' => 'Room is not available'], 400);
        }

        $startDate = Carbon::parse($request->start_date)->startOfDay();
        $rentalMonths = (int) $request->input('rental_months', 1);

        if ($rentalMonths < 1) {
            $rentalMonths = 1;
        }

        $effectiveEndDate = $request->filled('rental_months')
            ? (clone $startDate)->addMonthsNoOverflow($rentalMonths)->subDay()
            : ($request->filled('end_date') ? Carbon::parse($request->end_date)->startOfDay() : null);

        // Keep the booking price as the room's base price.
        $totalPrice = $room->price;

        $booking = Booking::create([
            'room_id' => $request->room_id,
            'user_id' => $request->user()->id,
            'start_date' => $request->start_date,
            'end_date' => $effectiveEndDate ? $effectiveEndDate->toDateString() : null,
            'total_price' => $totalPrice,
            'notes' => $request->notes,
            'status' => 'pending',
        ]);

        return response()->json($booking->load(['room', 'user']), 201);
    }

    public function show($id)
    {
        $booking = Booking::with(['room', 'user'])->findOrFail($id);

        // Check authorization
        $user = request()->user();
        if (!$user->isAdmin() &&
            $booking->user_id !== $user->id &&
            $booking->room->owner_id !== $user->id) {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        return response()->json($booking);
    }

    public function update(Request $request, $id)
    {
        $request->validate(['status' => 'required|in:pending,approved,rejected,cancelled,completed']);
        return DB::transaction(function () use ($request, $id) {
            $initial = Booking::findOrFail($id);
            $room = Room::whereKey($initial->room_id)->lockForUpdate()->firstOrFail();
            $booking = Booking::whereKey($id)->lockForUpdate()->firstOrFail();
            abort_unless($request->user()->isAdmin() || $room->owner_id === $request->user()->id, 403);
            $next = $request->status;
            if ($booking->status === $next) {
                return response()->json($booking->load(['room', 'user']));
            }
            $transitions = [
                'pending' => ['approved', 'rejected', 'cancelled'],
                'approved' => ['completed', 'cancelled'],
            ];
            abort_unless(in_array($next, $transitions[$booking->status] ?? [], true), 422, 'Invalid booking status transition.');
            if ($next === 'approved') {
                abort_if($room->status !== 'available' || $room->bookings()->where('status', 'approved')->exists(), 409, 'Room is already rented or unavailable.');
            }
            $previous = $booking->status;
            $booking->update(['status' => $next]);
            if ($next === 'approved') {
                $room->update(['status' => 'rented']);
            } elseif ($previous === 'approved' && !$room->bookings()->where('status', 'approved')->exists() && $room->status === 'rented') {
                $room->update(['status' => 'available']);
            }
            return response()->json($booking->load(['room', 'user']));
        });
    }

    public function destroy(Request $request, $id)
    {
        return DB::transaction(function () use ($request, $id) {
            $initial = Booking::findOrFail($id);
            $room = Room::whereKey($initial->room_id)->lockForUpdate()->firstOrFail();
            $booking = Booking::whereKey($id)->lockForUpdate()->firstOrFail();
            abort_unless($request->user()->isAdmin() || $booking->user_id === $request->user()->id, 403);
            abort_if(!$request->user()->isAdmin() && $booking->status !== 'pending', 422, 'Only pending bookings can be cancelled.');
            $wasApproved = $booking->status === 'approved';
            $booking->delete();
            if ($wasApproved && !$room->bookings()->where('status', 'approved')->exists() && $room->status === 'rented') {
                $room->update(['status' => 'available']);
            }
            return response()->json(['message' => 'Booking deleted successfully']);
        });
    }
}
