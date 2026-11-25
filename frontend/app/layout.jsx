import '../styles/app.css';

export const metadata = { title: 'Convenios · UNLPam', description: 'Gestión institucional de convenios' };

export default function RootLayout({ children }) {
    return <html lang="es"><body>{children}</body></html>;
}

