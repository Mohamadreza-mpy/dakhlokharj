import http from './http';

export async function getRooms() {
    const { data } = await http.get('/api/v1/rooms');
    return data.data ?? data;
}

export async function createRoom(payload) {
    const { data } = await http.post('/api/v1/rooms', payload);
    return data.data;
}

export async function getRoom(roomId) {
    const { data } = await http.get(`/api/v1/rooms/${roomId}`);
    return data.data;
}

export async function getMembers(roomId, active = true, { allPages = false } = {}) {
    const params = { per_page: 100 };
    if (active !== null) params.active = active;
    const url = `/api/v1/rooms/${roomId}/members`;
    const { data } = await http.get(url, { params });
    if (!allPages || !data.next_page_url) return data.data ?? data;

    const members = [...data.data];
    for (let page = 2; page <= data.last_page; page++) {
        const { data: nextPage } = await http.get(url, { params: { ...params, page } });
        members.push(...nextPage.data);
    }
    return members;
}

export async function createMember(roomId, payload) {
    const { data } = await http.post(`/api/v1/rooms/${roomId}/members`, payload);
    return data.data;
}

export async function updateMember(roomId, memberId, payload) {
    const { data } = await http.patch(`/api/v1/rooms/${roomId}/members/${memberId}`, payload);
    return data.data;
}

export async function getDashboard(roomId) {
    const { data } = await http.get(`/api/v1/rooms/${roomId}/dashboard`);
    return data.data;
}
