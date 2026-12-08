'use client'

import { useEffect, useState } from 'react'
import { useRouter } from 'next/navigation'
import Link from 'next/link'
import Image from 'next/image'
import { toast } from 'react-hot-toast'
import DashboardLayout from '@/components/layout/DashboardLayout'
import { getImageUrl } from '@/lib/utils'
import { useAuth } from '@/hooks/useAuth'
import { campaignService } from '@/lib/api/campaign'
import { useCampaigns } from '@/hooks/useCampaign'
import { Campaign } from '@/types'

export default function CampaignListPage() {
  const router = useRouter()
  const { user, loading: authLoading, isAuthenticated } = useAuth()
  const { data, loading: campaignsLoading, fetchCampaigns } = useCampaigns()
  const [status, setStatus] = useState<number>(0)
  
  const campaigns = data?.data || []
  const loading = authLoading || campaignsLoading

  useEffect(() => {
    if (!authLoading && !isAuthenticated) {
      router.push('/login')
    }
  }, [authLoading, isAuthenticated, router])

  useEffect(() => {
    if (isAuthenticated) {
      fetchCampaigns({ status: status || undefined })
    }
  }, [isAuthenticated, status, fetchCampaigns])

  const handleDelete = async (id: number) => {
    if (!confirm('Apakah Anda yakin ingin menghapus campaign ini?')) {
      return
    }

    try {
      await campaignService.delete(id)
      toast.success('Campaign berhasil dihapus')
      fetchCampaigns({ status: status || undefined })
    } catch (error) {
      console.error('Error deleting campaign:', error)
      toast.error('Gagal menghapus campaign')
    }
  }

  const formatCurrency = (amount: number) => {
    return new Intl.NumberFormat('id-ID', {
      style: 'currency',
      currency: 'IDR',
      minimumFractionDigits: 0,
    }).format(amount)
  }

  const formatDate = (date: string) => {
    return new Date(date).toLocaleDateString('id-ID', {
      day: 'numeric',
      month: 'short',
      year: 'numeric',
    })
  }

  const getProgress = (campaign: Campaign) => {
    if (campaign.target_amount === 0) return 0
    return Math.min((campaign.total_amount / campaign.target_amount) * 100, 100)
  }

  const getStatusLabel = (status: number) => {
    switch (status) {
      case 1:
        return { label: 'Pending', color: 'yellow' }
      case 2:
        return { label: 'Running', color: 'green' }
      case 3:
        return { label: 'Closed', color: 'gray' }
      default:
        return { label: 'Unknown', color: 'gray' }
    }
  }

  if (loading) {
    return (
      <DashboardLayout>
        <div className="flex items-center justify-center h-64">
          <div className="text-center">
            <div className="animate-spin rounded-full h-12 w-12 border-b-2 border-primary-600 mx-auto"></div>
            <p className="mt-4 text-gray-600">Memuat...</p>
          </div>
        </div>
      </DashboardLayout>
    )
  }

  if (!isAuthenticated) {
    return null
  }

  return (
    <DashboardLayout>
      <div className="mb-6">
        <div className="flex flex-col gap-4 sm:flex-row sm:justify-between sm:items-center">
          <div className="min-w-0">
            <h1 className="text-2xl font-bold text-gray-900">Campaign</h1>
            <p className="mt-1 text-sm text-gray-600">Kelola campaign Anda</p>
          </div>
          {(user?.level === 'administrator' || user?.level === 'root') && (
            <Link
              href="/campaign/create"
              className="btn btn-primary"
            >
              Tambah Campaign Baru
            </Link>
          )}
        </div>
      </div>

      <div className="mb-4 flex flex-wrap gap-2">
        <button
          onClick={() => setStatus(0)}
          className={`px-4 py-2 rounded-lg text-sm font-medium ${
            status === 0
              ? 'bg-primary-600 text-white'
              : 'bg-white text-gray-700 hover:bg-gray-50'
          }`}
        >
          Semua
        </button>
        <button
          onClick={() => setStatus(1)}
          className={`px-4 py-2 rounded-lg text-sm font-medium ${
            status === 1
              ? 'bg-primary-600 text-white'
              : 'bg-white text-gray-700 hover:bg-gray-50'
          }`}
        >
          Pending
        </button>
        <button
          onClick={() => setStatus(2)}
          className={`px-4 py-2 rounded-lg text-sm font-medium ${
            status === 2
              ? 'bg-primary-600 text-white'
              : 'bg-white text-gray-700 hover:bg-gray-50'
          }`}
        >
          Running
        </button>
        <button
          onClick={() => setStatus(3)}
          className={`px-4 py-2 rounded-lg text-sm font-medium ${
            status === 3
              ? 'bg-primary-600 text-white'
              : 'bg-white text-gray-700 hover:bg-gray-50'
          }`}
        >
          Closed
        </button>
      </div>

      <div className="bg-white rounded-lg shadow overflow-hidden">
        <div className="overflow-x-auto">
          <table className="min-w-[58rem] divide-y divide-gray-200">
            <thead className="bg-gray-50">
              <tr>
                <th className="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">
                  Campaign
                </th>
                <th className="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">
                  PIC
                </th>
                <th className="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">
                  Start Date
                </th>
                <th className="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">
                  End Date
                </th>
                <th className="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">
                  Target Amount
                </th>
                <th className="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">
                  Progress
                </th>
                <th className="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">
                  Status
                </th>
                {(user?.level === 'administrator' || user?.level === 'root') && (
                  <th className="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">
                    Action
                  </th>
                )}
              </tr>
            </thead>
            <tbody className="bg-white divide-y divide-gray-200">
              {campaigns.length === 0 ? (
                <tr>
                  <td colSpan={8} className="px-6 py-4 text-center text-gray-500">
                    Tidak ada campaign
                  </td>
                </tr>
              ) : (
                campaigns.map((campaign) => {
                  const progress = getProgress(campaign)
                  const statusInfo = getStatusLabel(campaign.status)
                  const imagePath = campaign.image && campaign.image.length > 0 ? campaign.image[0].picture_path : null
                  const imageUrl = imagePath 
                    ? (imagePath.startsWith('http') ? imagePath : getImageUrl(`/storage/campaign_pictures/${imagePath}`))
                    : '/placeholder-image.jpg'

                  return (
                    <tr key={campaign.id} className="hover:bg-gray-50">
                      <td className="px-6 py-4 whitespace-nowrap">
                        <div className="flex items-center">
                          <div className="flex-shrink-0 h-10 w-10 relative">
                            <Image
                              className="rounded-full object-cover"
                              src={imageUrl}
                              alt={campaign.name}
                              fill
                              sizes="40px"
                            />
                          </div>
                          <div className="ml-4">
                            <Link
                              href={`/campaign/${campaign.id}`}
                              className="text-sm font-medium text-gray-900 hover:text-primary-600"
                            >
                              {campaign.name}
                            </Link>
                            {campaign.category && (
                              <div className="text-sm text-gray-500">{campaign.category.name}</div>
                            )}
                          </div>
                        </div>
                      </td>
                      <td className="px-6 py-4 whitespace-nowrap text-sm text-gray-900">
                        {campaign.pic || '-'}
                      </td>
                      <td className="px-6 py-4 whitespace-nowrap text-sm text-gray-900">
                        {formatDate(campaign.start_date)}
                      </td>
                      <td className="px-6 py-4 whitespace-nowrap text-sm text-gray-900">
                        {formatDate(campaign.end_date)}
                      </td>
                      <td className="px-6 py-4 whitespace-nowrap text-sm text-gray-900">
                        {formatCurrency(campaign.target_amount)}
                      </td>
                      <td className="px-6 py-4 whitespace-nowrap">
                        <div className="flex items-center">
                          <div className="w-full bg-gray-200 rounded-full h-2 mr-2">
                            <div
                              className={`h-2 rounded-full ${
                                progress >= 100 ? 'bg-green-600' : 'bg-primary-600'
                              }`}
                              style={{ width: `${progress}%` }}
                            ></div>
                          </div>
                          <span className="text-sm text-gray-600">{progress.toFixed(0)}%</span>
                        </div>
                      </td>
                      <td className="px-6 py-4 whitespace-nowrap">
                        <span
                          className={`px-2 inline-flex text-xs leading-5 font-semibold rounded-full bg-${statusInfo.color}-100 text-${statusInfo.color}-800`}
                        >
                          {statusInfo.label}
                        </span>
                      </td>
                      {(user?.level === 'administrator' || user?.level === 'root') && (
                        <td className="px-6 py-4 whitespace-nowrap text-sm font-medium">
                          <div className="flex space-x-2">
                            <Link
                              href={`/campaign/${campaign.id}/edit`}
                              className="text-primary-600 hover:text-primary-900"
                            >
                              Edit
                            </Link>
                            <button
                              onClick={() => handleDelete(campaign.id)}
                              className="text-red-600 hover:text-red-900"
                            >
                              Hapus
                            </button>
                          </div>
                        </td>
                      )}
                    </tr>
                  )
                })
              )}
            </tbody>
          </table>
        </div>
      </div>
    </DashboardLayout>
  )
}
