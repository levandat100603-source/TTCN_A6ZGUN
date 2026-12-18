import api from './api';
import { roomService, bookingService, userService, authService } from './services';

jest.mock('./api', () => ({ get: jest.fn() }));
beforeEach(() => api.get.mockReset());

test('room listing includes later pages for local search and filtering', async () => {
  api.get.mockResolvedValueOnce({ data: { data: [{ id: 1 }], last_page: 2, total: 2 } });
  api.get.mockResolvedValueOnce({ data: { data: [{ id: 51 }], last_page: 2, total: 2 } });
  const result = await roomService.getRooms({ per_page: 50 });
  expect(result.data.map((room) => room.id)).toEqual([1, 51]);
  expect(api.get).toHaveBeenLastCalledWith('/rooms', { params: { per_page: 50, page: 2 } });
});

test('dashboard requests remain limited to the explicitly selected page', async () => {
  api.get.mockResolvedValue({ data: { data: [{ id: 1 }], last_page: 20, total: 100 } });
  const result = await bookingService.getBookings({ per_page: 5, page: 1 });
  expect(api.get).toHaveBeenCalledTimes(1);
  expect(result.total).toBe(100);
});

test('user management includes users beyond the first 15 accounts', async () => {
  api.get.mockResolvedValueOnce({ data: { data: [{ id: 1 }], last_page: 2 } });
  api.get.mockResolvedValueOnce({ data: { data: [{ id: 16 }], last_page: 2 } });
  expect((await userService.getUsers()).data).toEqual([{ id: 1 }, { id: 16 }]);
});

test('failure on a later page is reported instead of showing incomplete results', async () => {
  api.get.mockResolvedValueOnce({ data: { data: [{ id: 1 }], last_page: 2 } });
  api.get.mockRejectedValueOnce(new Error('Network error'));
  await expect(roomService.getRooms()).rejects.toThrow('Network error');
});

test('corrupted stored user does not crash protected pages', () => {
  localStorage.setItem('token', 'test');
  localStorage.setItem('user', '{broken-json');
  expect(authService.getCurrentUser()).toBeNull();
  expect(authService.isAuthenticated()).toBe(false);
  localStorage.clear();
});
