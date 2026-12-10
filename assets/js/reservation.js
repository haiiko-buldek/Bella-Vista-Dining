// File: assets/js/reservation.js
document.addEventListener('DOMContentLoaded', () => {
    const zoneButtons = document.querySelectorAll('[data-zone-filter]');
    const tableNodes = document.querySelectorAll('[data-table-id]');
    const hiddenTableInput = document.getElementById('bvdSelectedTableId');
    const detailBox = document.getElementById('bvdTableDetailBox');
    const guestInput = document.getElementById('bvdGuestCountInput');

    function formatPesoJs(num) {
        return '₱' + Number(num || 0).toLocaleString('en-PH', {
            minimumFractionDigits: 2,
            maximumFractionDigits: 2
        });
    }

    zoneButtons.forEach((btn) => {
        btn.addEventListener('click', () => {
            zoneButtons.forEach((b) => b.classList.remove('is-active'));
            btn.classList.add('is-active');
            const zone = btn.dataset.zoneFilter;
            tableNodes.forEach((node) => {
                const nodeZone = node.dataset.zone;
                node.style.display = (zone === 'all' || nodeZone === zone) ? '' : 'none';
            });
        });
    });

    tableNodes.forEach((node) => {
        node.addEventListener('click', () => {
            if (node.disabled) return;

            tableNodes.forEach((n) => {
                if (n.classList.contains('status-selected')) {
                    n.classList.remove('status-selected');
                    n.classList.add('status-available');
                }
            });

            node.classList.remove('status-available');
            node.classList.add('status-selected');

            if (hiddenTableInput) {
                hiddenTableInput.value = node.dataset.tableId || '';
            }

            const guests = parseInt(guestInput ? guestInput.value : (node.dataset.minCap || '2'), 10) || 2;
            const zone = node.dataset.zone;
            const stdCap = parseInt(node.dataset.stdCap || '4', 10);
            const baseFee = parseFloat(node.dataset.fee || '0');
            const minOrder = parseFloat(node.dataset.minOrder || '0');
            const extraRate = parseFloat(node.dataset.extraFee || '300');

            let extraPax = 0;
            let extraAmt = 0;
            if (zone === 'vip' && guests > stdCap) {
                extraPax = guests - stdCap;
                extraAmt = extraPax * extraRate;
            }
            const totalFee = baseFee + extraAmt;

            if (detailBox) {
                detailBox.innerHTML = `
                    <h4 style="margin:0 0 6px;">${node.dataset.tableName} (${node.dataset.tableCode})</h4>
                    <p style="margin:0 0 10px; font-size:0.86rem; color:#595D52;">${node.dataset.desc || ''}</p>
                    <div style="font-size:0.86rem; line-height:1.75;">
                        <div><strong>Capacity:</strong> ${node.dataset.minCap}–${node.dataset.maxCap} guests</div>
                        <div><strong>Reservation Fee:</strong> ${formatPesoJs(totalFee)}${extraPax > 0 ? ` (includes ${extraPax} extra VIP guest @ ${formatPesoJs(extraRate)})` : ''}</div>
                        <div><strong>Minimum Order:</strong> ${minOrder > 0 ? formatPesoJs(minOrder) : 'None (Consumable fee applies)'}</div>
                    </div>
                `;
            }
        });
    });
});