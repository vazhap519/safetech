<style>
            .ic-head,.ic-location{display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:8px}
            .ic-head{background:#0a324b;color:#f8fafc;border-radius:16px;padding:18px;margin-bottom:12px}
            .ic-head small{color:#8ee4f5;font-weight:600;letter-spacing:.06em}
            .ic-head h2{font-size:22px;font-weight:700;margin:5px 0}
            .ic-head p{font-size:13px}
            .ic-head button{padding:10px 14px;border-radius:10px;color:#063450;background:#aeedfa;font-weight:600;cursor:pointer}
            .ic-filters{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,205px),1fr));gap:14px;margin:20px 0;align-items:end}
            .ic-filters label{font-size:13px;display:grid;gap:6px}
            .ic-filters label:last-child{display:flex;align-items:center;min-height:38px}
            .ic-location{font-size:12px;padding:7px 0;border-top:1px solid #8299af35}
            .ic-qty{padding:3px 8px;border-radius:6px;background:#8299af1c;font-variant-numeric:tabular-nums}
            .ic-qty.available{background:#c6f5e1;color:#075939}
            .ic-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,290px),1fr));gap:16px;margin:16px 0;align-items:start}
            .ic-grid article,.ic-nav button{border:1px solid #8299af55;border-radius:16px;padding:16px;overflow-wrap:anywhere}
            .ic-grid figure{height:165px;background:white;color:#526377;display:grid;place-items:center;border-radius:12px;border:1px solid #8299af33;margin-bottom:12px}
            .ic-grid img{max-width:95%;max-height:152px;object-fit:contain}
            .ic-grid h3{font-weight:700;font-size:16px;margin:5px 0}
            .ic-grid p,.ic-grid small,.ic-grid dl{font-size:13px;line-height:1.6}
            .ic-grid .ic-money{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,110px),1fr));gap:6px;margin:14px 0}
            .ic-money div{padding:10px;background:#8299af1a;border-radius:10px}
            .ic-money div:last-child,.ic-nav button[aria-current]{background:#007da322}
            .ic-money b{display:block;font-size:16px;font-variant-numeric:tabular-nums}
            .ic-grid summary{cursor:pointer;font-weight:600;padding:10px 0}
            .ic-grid dt{font-weight:bold;margin-top:8px}
            .ic-nav{display:flex;gap:6px;flex-wrap:wrap;align-items:center;margin:12px 0}
            .ic-nav button{min-width:40px;padding:8px;border-radius:10px;cursor:pointer}
            .ic-nav button:hover{border-color:#079dc3}

            .ic-filters label,.ic-grid article,.ic-money div{min-width:0}
            .ic-tag{display:inline-block;background:#0891b21a;padding:4px 9px;border-radius:8px;margin-bottom:8px}
            .ic-note{padding:12px 14px;border-left:4px solid #d97706;background:#d9770615;border-radius:6px;margin:12px 0;font-size:14px}
            .ic-grid article{height:100%}
            .ic-grid .ic-location{font-size:13px}
        </style>
