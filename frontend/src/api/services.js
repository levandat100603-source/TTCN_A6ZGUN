import api from './api';

async function getAllPages(path, params = {}) {
  const first = (await api.get(path, { params })).data;
  if (params.page || !first?.last_page || first.last_page <= 1) return first;
  const items = [...first.data];
  for (let page = 2; page <= first.last_page; page += 1) {
    const next = (await api.get(path, { params: { ...params, page } })).data;
    items.push(...next.data);
  }
  return { ...first, data: items };
}

export const authService = {
  async register(data) {
    const response = await api.post('/register', data);
    return response.data;
  },

  async verifyRegistration(data) {
    const response = await api.post('/register/verify', data);
    if (response.data.token) {
      localStorage.setItem('token', response.data.token);
      localStorage.setItem('user', JSON.stringify(response.data.user));
    }
    return response.data;
  },

  async resendRegistrationCode(data) {
    const response = await api.post('/register/resend-code', data);
    return response.data;
  },

  async login(email, password) {
    const response = await api.post('/login', { email, password });
    if (response.data.token) {
      localStorage.setItem('token', response.data.token);
      localStorage.setItem('user', JSON.stringify(response.data.user));
    }
    return response.data;
  },

  async logout() {
    try {
      await api.post('/logout');
    } finally {
      localStorage.removeItem('token');
      localStorage.removeItem('user');
    }
  },

  async getMe() {
    const response = await api.get('/me');
    return response.data;
  },

  getCurrentUser() {
    try {
      const userStr = localStorage.getItem('user');
      const user = userStr ? JSON.parse(userStr) : null;
      return user && typeof user === 'object' && user.id ? user : null;
    } catch {
      return null;
    }
  },

  isAuthenticated() {
    return !!localStorage.getItem('token') && !!this.getCurrentUser();
  },

  isAdmin() {
    const user = this.getCurrentUser();
    return user?.role === 'admin';
  },

  isSaler() {
    const user = this.getCurrentUser();
    return user?.role === 'saler';
  },
};

export const roomService = {
  async getRooms(params = {}) {
    return getAllPages('/rooms', params);
  },

  async getRoom(id) {
    const response = await api.get(`/rooms/${id}`);
    return response.data;
  },

  async createRoom(data) {
    const response = await api.post('/rooms', data);
    return response.data;
  },

  async updateRoom(id, data) {
    if (typeof FormData !== 'undefined' && data instanceof FormData) {
      data.append('_method', 'PUT');
      const response = await api.post(`/rooms/${id}`, data);
      return response.data;
    }

    const response = await api.put(`/rooms/${id}`, data);
    return response.data;
  },

  async deleteRoom(id) {
    const response = await api.delete(`/rooms/${id}`);
    return response.data;
  },

  async getMyRooms(params = {}) {
    return getAllPages('/my-rooms', params);
  },
};

export const bookingService = {
  async getBookings(params = {}) {
    return getAllPages('/bookings', params);
  },

  async getBooking(id) {
    const response = await api.get(`/bookings/${id}`);
    return response.data;
  },

  async createBooking(data) {
    const response = await api.post('/bookings', data);
    return response.data;
  },

  async updateBooking(id, status) {
    const response = await api.put(`/bookings/${id}`, { status });
    return response.data;
  },

  async deleteBooking(id) {
    const response = await api.delete(`/bookings/${id}`);
    return response.data;
  },
};

export const userService = {
  async getUsers() {
    return getAllPages('/users');
  },

  async getUser(id) {
    const response = await api.get(`/users/${id}`);
    return response.data;
  },

  async updateUser(id, data) {
    const response = await api.put(`/users/${id}`, data);
    return response.data;
  },

  async deleteUser(id) {
    const response = await api.delete(`/users/${id}`);
    return response.data;
  },
};

export const infoService = {
  async getDatabaseInfo() {
    const response = await api.get('/database-info');
    return response.data;
  },
};

export const ownerRegistrationRequestService = {
  async create(data) {
    const response = await api.post('/owner-registration-requests', data);
    return response.data;
  },

  async getMyLatest() {
    const response = await api.get('/owner-registration-requests/my-latest');
    return response.data;
  },

  async getAll(params = {}) {
    return getAllPages('/owner-registration-requests', params);
  },

  async review(id, data) {
    const response = await api.put(`/owner-registration-requests/${id}/review`, data);
    return response.data;
  },

  async markRejectedNoticeSeen(id) {
    const response = await api.post(`/owner-registration-requests/${id}/seen-rejected-notice`);
    return response.data;
  },

  async markApprovedNoticeSeen(id) {
    const response = await api.post(`/owner-registration-requests/${id}/seen-approved-notice`);
    return response.data;
  },
};
