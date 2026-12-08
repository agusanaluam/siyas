'use client'

import { ReactNode } from 'react'
import Header from './Header'
import Sidebar from './Sidebar'
import { SidebarProvider, useSidebar } from '@/contexts/SidebarContext'

interface DashboardLayoutProps {
  children: ReactNode
}

function DashboardLayoutContent({ children }: DashboardLayoutProps) {
  const { isCollapsed, isMobileOpen, closeSidebar } = useSidebar()

  return (
    <div className="min-h-screen overflow-x-hidden bg-gray-50">
      <Header />
      <div className="flex">
        <Sidebar />
        {isMobileOpen && (
          <button
            type="button"
            aria-label="Close sidebar"
            className="fixed inset-0 top-16 z-30 bg-gray-900/50 lg:hidden"
            onClick={closeSidebar}
          />
        )}
        <main className={`mt-16 min-w-0 flex-1 p-4 sm:p-6 transition-all duration-300 ${isCollapsed ? 'lg:ml-16' : 'lg:ml-64'}`}>
          {children}
        </main>
      </div>
    </div>
  )
}

export default function DashboardLayout({ children }: DashboardLayoutProps) {
  return (
    <SidebarProvider>
      <DashboardLayoutContent>{children}</DashboardLayoutContent>
    </SidebarProvider>
  )
}

