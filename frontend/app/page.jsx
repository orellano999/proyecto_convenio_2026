'use client';

import { useEffect, useState } from 'react';
import App from '../components/app.jsx';

export default function Page() {
    const [mounted, setMounted] = useState(false);
    useEffect(() => setMounted(true), []);
    return mounted ? <App /> : <p>Cargando convenios…</p>;
}

