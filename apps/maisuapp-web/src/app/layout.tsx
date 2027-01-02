import type { Metadata, Viewport } from "next";
import "./globals.css";

export const metadata: Metadata = {
  title: "MaisuApp — Serviços de confiança no Japão",
  description: "Encontre profissionais e serviços perto de você em toda a região de Chūgoku.",
  applicationName: "MaisuApp",
  appleWebApp: { capable: true, title: "MaisuApp", statusBarStyle: "default" },
};
export const viewport: Viewport = { themeColor: "#f6f8f5", width: "device-width", initialScale: 1 };
export default function RootLayout({ children }: Readonly<{ children: React.ReactNode }>) {
  return <html lang="pt-BR"><body>{children}</body></html>;
}
