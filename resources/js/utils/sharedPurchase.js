export function calculateEqualShares(amount, memberIds) {
    if (!amount || !memberIds.length) return [];

    const sortedMemberIds = [...memberIds].sort((left, right) => left - right);
    const total = BigInt(amount);
    const memberCount = BigInt(sortedMemberIds.length);
    const baseAmount = Number(total / memberCount);
    const remainder = Number(total % memberCount);

    return sortedMemberIds.map((memberId, index) => ({
        room_member_id: memberId,
        amount_toman: baseAmount + (index < remainder ? 1 : 0),
    }));
}
